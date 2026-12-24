#!/usr/bin/env node
'use strict';

const fs = require('fs');
const path = require('path');
const { chromium } = require('@playwright/test');

function loadDotEnv(filePath) {
	if (!fs.existsSync(filePath)) {
		return;
	}
	for (const line of fs.readFileSync(filePath, 'utf8').split('\n')) {
		const trimmed = line.trim();
		if (trimmed === '' || trimmed.startsWith('#')) {
			continue;
		}
		const eq = trimmed.indexOf('=');
		if (eq === -1) {
			continue;
		}
		const key = trimmed.slice(0, eq).trim();
		let value = trimmed.slice(eq + 1).trim();
		if ((value.startsWith('"') && value.endsWith('"')) || (value.startsWith("'") && value.endsWith("'"))) {
			value = value.slice(1, -1);
		}
		if (process.env[key] === undefined) {
			process.env[key] = value;
		}
	}
}

loadDotEnv(path.join(__dirname, '.env'));

module.exports = async function globalSetup() {
	const { acquireSharedInstanceLock } = await import('./shared-instance-lock.mjs')
	await acquireSharedInstanceLock('projectcheck')
	const { resetE2eUserState } = await import('../../_shared/e2e/reset-e2e-user-state.mjs')
	resetE2eUserState()
	const user = process.env.E2E_USER;
	const pass = process.env.E2E_PASS || process.env.E2E_PASSWORD;
	if (!user || !pass) {
		console.warn('[projectcheck:e2e] Skipping auth setup: set E2E_USER and E2E_PASS in e2e/.env');
		return;
	}

	const base = (process.env.BASE_URL || 'http://localhost:8081').replace(/\/$/, '');
	const loginUrl = process.env.E2E_LOGIN_URL || `${base}/index.php/login`;
	const outputPath = process.env.E2E_STORAGE_STATE
		? path.resolve(process.env.E2E_STORAGE_STATE)
		: path.resolve(__dirname, '..', '.auth', 'storage-state.json');

	fs.mkdirSync(path.dirname(outputPath), { recursive: true });
	if (fs.existsSync(outputPath)) {
		fs.unlinkSync(outputPath);
	}

	const executablePath = process.env.E2E_CHROMIUM_EXECUTABLE || undefined;
	const browser = await chromium.launch({ headless: true, executablePath });
	const context = await browser.newContext();
	const page = await context.newPage();

	await page.goto(loginUrl, { waitUntil: 'domcontentloaded' });

	const upgrade = page.getByRole('heading', { name: /app update required|app-aktualisierung erforderlich/i });
	if (await upgrade.isVisible({ timeout: 3000 }).catch(() => false)) {
		await browser.close();
		throw new Error(
			'[projectcheck:e2e] Nextcloud needs occ upgrade before E2E. Run: docker compose exec -u www-data nextcloud php occ upgrade',
		);
	}

	const accountField = page.locator('#user, input[name="user"]').first();
	const passwordField = page.locator('#password, input[name="password"]').first();
	await accountField.waitFor({ state: 'visible', timeout: 15_000 });
	await accountField.fill(user);
	await passwordField.fill(pass);
	const submit = page.locator('button[type="submit"], input[type="submit"]').first();
	await submit.click();

	try {
		await page.waitForURL((url) => !url.pathname.includes('/login'), { timeout: 30_000 });
	} catch {
		const body = (await page.locator('body').innerText().catch(() => '')).slice(0, 500);
		await browser.close();
		throw new Error(
			`[projectcheck:e2e] Login failed — check E2E_USER / E2E_PASS in e2e/.env. Page said: ${body}`,
		);
	}

	// Verify ProjectCheck is reachable while authenticated.
	// One reload retry: under concurrent farm PHPUnit/E2E load the first paint can miss #app-content.
	const appContent = page.locator('#app-content');
	let dashboardOk = false;
	for (let attempt = 0; attempt < 2; attempt++) {
		await page.goto(`${base}/index.php/apps/projectcheck/dashboard`, { waitUntil: 'domcontentloaded' });
		dashboardOk = await appContent
			.waitFor({ state: 'visible', timeout: 15_000 })
			.then(() => true)
			.catch(() => false);
		if (dashboardOk) {
			break;
		}
	}
	if (!dashboardOk) {
		await browser.close();
		throw new Error('[projectcheck:e2e] ProjectCheck dashboard did not load after login');
	}

	await context.storageState({ path: outputPath });
	await browser.close();

	process.env.E2E_STORAGE_STATE = outputPath;
	console.log(`[projectcheck:e2e] Fresh storage state: ${outputPath}`);
};
