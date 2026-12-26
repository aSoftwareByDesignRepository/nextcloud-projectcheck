import { chromium } from '@playwright/test';
import crypto from 'node:crypto';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const appRoot = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..', '..');
const outDir = path.resolve(process.argv[2] || path.join(appRoot, 'output', 'responsive-table-cards-geometry'));
const widths = [320, 375, 768, 1024, 1280];

const longWord = 'Zeiterfassungsfreigabeworkflowkonfigurationsverwaltungseinstellungenuebersichtsseite';
const longDescription = `${longWord} wurde mit einem aussergewoehnlich langen Abrechnungskommentar und einer zusaetzlichen Konfigurationsfreigabe versehen`;
const longCustomer = 'Musterfirma-fuer-Zeiterfassungsfreigabeworkflowkonfiguration-GmbH';
const longUser = 'Alexandra Zeiterfassungsfreigabeworkflowkonfiguration';

function cssText(rel) {
	const full = path.join(appRoot, rel);
	let text = fs.readFileSync(full, 'utf8');
	if (rel === 'css/app.css') {
		text = text.replace(/^@import[^\n]+\n/gm, '');
	}
	return text;
}

function cssEvidence(paths) {
	return paths.map((rel) => {
		const bytes = fs.readFileSync(path.join(appRoot, rel));
		return {
			path: rel,
			sha256: crypto.createHash('sha256').update(bytes).digest('hex'),
			bytes: bytes.length,
		};
	});
}

const baseCss = [
	'css/common/tokens.css',
	'css/common/colors.css',
	'css/app.css',
	'css/common/shell.css',
	'css/common/app-layout.css',
	'css/common/mobile-nav.css',
	'css/common/accessibility.css',
	'css/common/stats-panel.css',
];

const chromeReset = `
:root {
	--color-main-text: #1b1b1b;
	--color-main-background: #ffffff;
	--color-text-maxcontrast: #4d4d4d;
	--color-border: #d7d7d7;
	--color-border-dark: #c4c4c4;
	--color-border-maxcontrast: #767676;
	--color-background-hover: #f2f2f2;
	--color-background-dark: #e9e9e9;
	--color-primary-element: #006aa3;
	--color-primary-element-text: #ffffff;
	--color-primary-element-light: #b7dcea;
	--color-error: #c02828;
	--color-error-text: #8f1d1d;
	--color-element-error: #c02828;
	--color-warning: #fff4d6;
	--color-warning-text: #7a5700;
	--color-element-warning: #eca700;
	--color-success: #d8f3da;
	--color-success-text: #1d6b2f;
	--color-element-success: #46ba61;
}
html, body { margin: 0; padding: 0; min-height: 100%; }
body {
	font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Oxygen-Sans, Cantarell, Ubuntu, "Helvetica Neue", Arial, sans-serif;
	font-size: 15px;
	line-height: 1.45;
	background: var(--color-main-background, #fff);
	color: var(--color-main-text, #222);
}
*, *::before, *::after { box-sizing: border-box; }
#content.app-projectcheck { min-height: 100vh; }
#app-content.pc-app { width: 100%; max-width: 100%; min-width: 0; padding: 0 12px 32px; }
a { color: inherit; }
`;

const iconSvgs = {
	eye: '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M2 12s3-7 10-7 10 7 10 7-3 7-10 7-10-7-10-7Z"/><circle cx="12" cy="12" r="3"/></svg>',
	edit: '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M17 3a2.85 2.83 0 1 1 4 4L7.5 20.5 2 22l1.5-5.5Z"/></svg>',
	'trash-2': '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 6h18"/><path d="M8 6V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"/><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6"/></svg>',
	briefcase: '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect width="20" height="14" x="2" y="7" rx="2"/><path d="M16 21V5a2 2 0 0 0-2-2h-4a2 2 0 0 0-2 2v16"/></svg>',
};

function lucide(name) {
	return `<span data-lucide="${name}" class="lucide-icon" aria-hidden="true">${iconSvgs[name] || ''}</span>`;
}

function actions(count = 2) {
	const icons = ['eye', 'edit', 'trash-2'].slice(0, count);
	return `<div class="action-items" role="group" aria-label="Row actions">${icons.map((icon) => `<a href="#" class="action-item action-item--${icon === 'trash-2' ? 'danger' : icon === 'edit' ? 'edit' : 'view'}" title="${icon} row" aria-label="${icon} row">${lucide(icon)}</a>`).join('')}</div>`;
}

const typeChip = `<span class="project-type-chip" data-project-type="client" title="Client Project Type"><span class="project-type-icon" data-project-type="client" aria-hidden="true">${lucide('briefcase')}</span><span class="hidden-visually sr-only">Client Project Type</span></span>`;
const typeCell = `<td data-label="Type" class="type-cell">${typeChip}</td>`;

function projectNameCell(tag = 'td') {
	return `<${tag} ${tag === 'th' ? 'scope="row"' : ''} class="project-name-cell" data-label="Name"><div class="project-name-content"><a href="#" class="project-title">${longWord}</a><div class="project-badges"><span class="priority-badge priority-high">Sehr hohe kritische Prioritaetsfreigabe</span><span class="budget-warning-badge critical" title="Budget exceeded"><span data-lucide="alert-triangle" class="lucide-icon" aria-hidden="true"></span>Budgetueberschreitung kritisch</span></div></div></${tag}>`;
}

function budgetCell() {
	return `<td class="budget-cell" data-label="Budget"><div class="budget-info-compact"><div class="budget-main"><div class="budget-line"><span class="budget-label">Total Budget:</span><span class="budget-total">EUR 123456.78</span></div><div class="budget-line"><span class="budget-label">Used:</span><span class="budget-used">EUR 98765.43</span></div><div class="budget-line"><span class="budget-label">Remaining:</span><span class="budget-remaining critical">EUR 24691.35</span></div></div><div class="budget-secondary"><span class="budget-percentage critical">117% used</span></div></div></td>`;
}

function progressCell() {
	return `<td class="progress-cell" data-label="Progress"><div class="progress-cell"><div class="progress-bar" role="progressbar" aria-valuenow="117" aria-valuemin="0" aria-valuemax="100"><div class="progress-fill" style="width: 100%"></div></div><span class="progress-text">117%</span></div></td>`;
}

function invoicingCell() {
	return `<td class="col-invoicing" data-label="Invoicing"><div class="pc-invoicing-cell"><span class="pc-settlement-chip pc-settlement-chip--open">Invoice approval workflow open</span><div class="pc-settlement-progress pc-settlement-progress--compact"><span class="pc-settlement-progress__bar"><span style="width: 42%"></span></span><span class="pc-settlement-progress__label">42%</span></div></div></td>`;
}

function projectTable(rowHeader = false) {
	return `<div class="pc-list-table-wrap projectcheck-table-wrap" tabindex="0" role="region" aria-label="Projects"><table class="grid projects-table pc-data-table ${rowHeader ? 'pc-customer-projects-table ' : ''}pc-table--responsive"><caption class="pc-sr-only">Projects</caption><thead><tr><th scope="col" data-sort="name">Name</th>${rowHeader ? '<th scope="col">Type</th>' : '<th scope="col">Customer</th><th scope="col">Type</th>'}<th scope="col">Status</th><th scope="col">Budget</th><th scope="col">Progress</th><th scope="col" class="col-invoicing">Invoicing</th><th scope="col" class="col-actions">Actions</th></tr></thead><tbody><tr class="project-row budget-status-critical" data-project-id="42">${projectNameCell(rowHeader ? 'th' : 'td')}${rowHeader ? '' : `<td data-label="Customer">${longCustomer}</td>`}${typeCell}<td data-label="Status"><span class="status-badge status-in-progress">In ongoing critical implementation</span></td>${budgetCell()}${progressCell()}${invoicingCell()}<td class="col-actions" data-label="Actions">${actions(3)}</td></tr></tbody></table></div>`;
}

function customersTable() {
	return `<div class="pc-list-table-wrap" tabindex="0" role="region" aria-label="Customers"><table class="grid customers-table pc-data-table pc-table--responsive"><thead><tr><th scope="col">Name</th><th scope="col">Email</th><th scope="col">Phone</th><th scope="col">Contact</th><th scope="col">Projects</th><th scope="col" class="col-outstanding">Outstanding</th><th scope="col" class="col-invoicing">Invoicing</th><th scope="col" class="col-actions">Actions</th></tr></thead><tbody><tr data-customer-id="7"><td data-label="Name"><a href="#">${longCustomer}</a></td><td data-label="Email"><a href="#">zeiterfassungsfreigabeworkflowkonfiguration@example.invalid</a></td><td data-label="Phone">+49 30 123456789012345</td><td data-label="Contact">${longUser}</td><td data-label="Projects">123</td><td class="col-outstanding" data-label="Outstanding"><span class="pc-invoicing-cell__outstanding">123.45 h · EUR 98765.43</span></td><td class="col-invoicing" data-label="Invoicing"><div class="pc-invoicing-cell"><span class="pc-settlement-chip pc-settlement-chip--open">Approval workflow open</span><div class="pc-settlement-progress pc-settlement-progress--compact"><span class="pc-settlement-progress__bar"><span style="width: 35%"></span></span><span class="pc-settlement-progress__label">35%</span></div></div></td><td class="col-actions" data-label="Actions">${actions(3)}</td></tr></tbody></table></div>`;
}

function timeEntriesTable({ selection = false, project = true, user = true, type = false } = {}) {
	const cols = `${selection ? '<col class="col-select">' : ''}<col class="col-date">${project ? '<col class="col-project">' : ''}${type ? '<col class="col-type">' : ''}<col class="col-customer">${user ? '<col class="col-user">' : ''}<col class="col-hours"><col class="col-settlement"><col class="col-description"><col class="col-actions">`;
	const heads = `${selection ? '<th scope="col" class="col-select"><label class="pc-billing-select-hit" for="pc-billing-select-all"><input type="checkbox" id="pc-billing-select-all" aria-label="Select all"></label></th>' : ''}<th scope="col">Date</th>${project ? '<th scope="col">Project</th>' : ''}${type ? '<th scope="col" class="col-type">Type</th>' : ''}${type ? '<th scope="col">Customer</th>' : ''}${user ? '<th scope="col">User</th>' : ''}<th scope="col" class="col-hours">Hours</th><th scope="col" class="col-settlement">Settlement</th><th scope="col">Description</th><th scope="col" class="col-actions">Actions</th>`;
	const cells = `${selection ? '<td class="col-select" data-label="Select"><label class="pc-billing-select-hit"><input type="checkbox" class="pc-billing-select" value="9" aria-label="Select entry"></label></td>' : ''}<td data-label="Date">26.12.2026</td>${project ? `<td data-label="Project"><a href="#">${longWord}</a></td>` : ''}${type ? typeCell + '<td data-label="Customer">Long customer organisation</td>' : ''}${user ? `<td data-label="User">${longUser}</td>` : ''}<td class="col-hours" data-label="Hours"><span class="time-entries-hours-value">123456.78h</span></td><td class="col-settlement" data-label="Settlement"><span class="pc-settlement-chip pc-settlement-chip--open">Invoice approval workflow open</span></td><td class="description-cell" data-label="Description" title="${longDescription}"><span class="description-cell__text">${longDescription}</span></td><td class="col-actions" data-label="Actions">${actions(2)}</td>`;
	const foot = selection ? `<tfoot class="time-entries-summary"><tr><th scope="row" colspan="${project ? 7 : 5}">Selected and page totals</th><td class="time-entries-summary__figures"><span>246913.56h</span><span>EUR 987654.32</span></td><td></td></tr></tfoot>` : '';
	return `<div class="pc-list-table-wrap time-entries-table-wrap" tabindex="0" role="region" aria-label="Time entries"><table class="grid time-entries-table pc-data-table pc-table--responsive" id="time-entries-table"><caption class="pc-sr-only">Time entries</caption><colgroup>${cols}</colgroup><thead><tr>${heads}</tr></thead><tbody><tr data-entry-id="9" data-project-id="42" data-user-id="fixture" data-project-type="client" data-date-iso="2026-12-26" data-entry-hours="123456.78" data-billing-status="open" data-can-settle="1">${cells}</tr></tbody>${foot}</table></div>`;
}

function employeesTable() {
	return `<div class="pc-list-table-wrap employees-table-wrap" tabindex="0" role="region" aria-label="Employees"><table class="grid employees-table pc-data-table pc-table--responsive"><caption class="pc-sr-only">Employees ranked by total revenue</caption><thead><tr><th scope="col" class="col-rank">Rank</th><th scope="col">Employee</th><th scope="col" class="col-num">Hours</th><th scope="col" class="col-num">Revenue</th><th scope="col" class="col-num">Rate</th><th scope="col" class="col-actions">Actions</th></tr></thead><tbody id="employees-tbody"><tr><td class="col-rank" data-label="Rank"><span class="rank-badge">#123</span></td><th scope="row" class="employee-name-cell" data-label="Employee"><a href="#">${longUser}</a></th><td class="col-num" data-label="Hours">123456.7h</td><td class="col-num" data-label="Revenue">EUR 987654.32</td><td class="col-num" data-label="Rate">EUR 1234.56/h</td><td class="col-actions" data-label="Actions">${actions(1)}</td></tr></tbody></table></div>`;
}

function employeeRatesTable() {
	return `<div class="pc-list-table-wrap employee-rates-table-wrap" tabindex="0" role="region" aria-label="Hourly rate history"><table class="grid pc-data-table employee-rates-table pc-table--responsive"><caption class="pc-sr-only">Hourly rate history</caption><thead><tr><th scope="col">Effective from</th><th scope="col">Hourly rate (EUR)</th></tr></thead><tbody><tr><td data-label="Effective from">26.12.2026</td><td data-label="Hourly rate (EUR)">EUR 1234.56</td></tr></tbody></table></div>`;
}

function typeAnalysisTable() {
	const share = (label, value) => `<td data-label="${label}"><div class="pc-type-analysis__share" role="img" aria-label="${label}: ${value}"><span class="pc-type-analysis__share-value">${value}</span><span class="pc-type-analysis__share-track" aria-hidden="true"><span class="pc-type-analysis__share-fill" style="width: 67%"></span></span></div></td>`;
	return `<section class="pc-type-analysis" aria-labelledby="pc-type-analysis-heading"><article class="pc-type-analysis__year" aria-labelledby="pc-type-year"><div class="pc-type-analysis__table-wrap" tabindex="0" role="region" aria-label="Project type table"><table class="pc-type-analysis__table pc-table--responsive"><caption class="pc-sr-only">Project types for 2026</caption><thead><tr><th scope="col">Type</th><th scope="col">Hours</th><th scope="col">Cost</th><th scope="col">Entries</th><th scope="col">Hours Share</th><th scope="col">Cost Share</th></tr></thead><tbody><tr><th scope="row" data-label="Type"><span class="pc-type-analysis__type">${lucide('briefcase')}<span>${longWord}</span></span></th><td class="pc-type-analysis__num" data-label="Hours">123456.7h</td><td class="pc-type-analysis__num" data-label="Cost">EUR 987654.32</td><td class="pc-type-analysis__num" data-label="Entries">12345</td>${share('Hours Share', '67.89%')}${share('Cost Share', '76.54%')}</tr></tbody></table></div></article></section>`;
}

function panel(content, appClass, sectionContent = false) {
	const body = sectionContent ? `<div class="section-content">${content}</div>` : content;
	return `<div id="content" class="app-projectcheck"><div id="app-content" class="pc-app ${appClass}"><main class="pc-page"><div class="section pc-list-panel pc-section">${body}</div></main></div></div>`;
}

const cases = [
	{
		id: 'customer-detail-projects',
		template: 'templates/customer-detail.php',
		appClass: 'pc-app--customer-detail',
		css: ['css/projects.css', 'css/customers.css', 'css/budget-alerts.css', 'css/navigation.css', 'css/common/progress-bars.css', 'css/common/list-table.css', 'css/common/productivity.css', 'css/common/detail-layout.css'],
		html: panel(projectTable(true), 'pc-app--customer-detail'),
	},
	{
		id: 'customers-index',
		template: 'templates/customers.php',
		appClass: 'pc-app--customers',
		css: ['css/customers.css', 'css/navigation.css', 'css/common/list-table.css', 'css/common/list-layout.css', 'css/common/filters.css'],
		html: panel(customersTable(), 'pc-app--customers'),
	},
	{
		id: 'dashboard-time-entries',
		template: 'templates/dashboard.php',
		appClass: 'pc-app--dashboard',
		css: ['css/dashboard.css', 'css/projects.css', 'css/budget-alerts.css', 'css/navigation.css', 'css/common/progress-bars.css', 'css/common/list-table.css', 'css/common/productivity.css'],
		html: panel(timeEntriesTable({ project: true, user: true }), 'pc-app--dashboard'),
	},
	{
		id: 'employee-detail-rates',
		template: 'templates/employee-detail.php',
		appClass: 'pc-app--employee-detail',
		css: ['css/projects.css', 'css/navigation.css', 'css/common/progress-bars.css', 'css/common/list-table.css', 'css/common/productivity.css', 'css/employee-detail.css', 'css/common/detail-layout.css'],
		html: panel(employeeRatesTable(), 'pc-app--employee-detail', true),
	},
	{
		id: 'employees-index',
		template: 'templates/employees.php',
		appClass: 'pc-app--employees',
		css: ['css/projects.css', 'css/navigation.css', 'css/common/list-table.css', 'css/common/list-layout.css', 'css/common/filters.css'],
		html: panel(employeesTable(), 'pc-app--employees'),
	},
	{
		id: 'project-type-analysis',
		template: 'templates/parts/pc-project-type-years.php',
		appClass: 'pc-app--customer-detail',
		css: ['css/projects.css', 'css/customers.css', 'css/budget-alerts.css', 'css/navigation.css', 'css/common/progress-bars.css', 'css/common/list-table.css', 'css/common/productivity.css', 'css/common/detail-layout.css'],
		html: panel(typeAnalysisTable(), 'pc-app--customer-detail'),
	},
	{
		id: 'project-detail-time-entries',
		template: 'templates/project-detail.php',
		appClass: 'pc-app--project-detail',
		css: ['css/projects.css', 'css/project-detail.css', 'css/budget-alerts.css', 'css/navigation.css', 'css/common/progress-bars.css', 'css/common/filters.css', 'css/common/list-table.css', 'css/common/detail-layout.css'],
		html: panel(timeEntriesTable({ project: false, user: true }), 'pc-app--project-detail'),
	},
	{
		id: 'projects-index',
		template: 'templates/projects.php',
		appClass: 'pc-app--projects',
		css: ['css/projects.css', 'css/navigation.css', 'css/common/list-table.css', 'css/common/list-layout.css', 'css/common/filters.css'],
		html: panel(projectTable(false), 'pc-app--projects'),
	},
	{
		id: 'time-entries-index',
		template: 'templates/time-entries.php',
		appClass: 'pc-app--time-entries',
		css: ['css/time-entries.css', 'css/navigation.css', 'css/common/list-table.css', 'css/common/list-layout.css', 'css/common/filters.css'],
		html: panel(timeEntriesTable({ selection: true, project: true, user: true, type: true }), 'pc-app--time-entries'),
	},
];

function buildDocument(testCase) {
	const ordered = [];
	for (const rel of [...baseCss, ...testCase.css]) {
		if (!ordered.includes(rel)) ordered.push(rel);
	}
	const css = ordered.map(cssText).join('\n');
	return {
		cssFiles: ordered,
		html: `<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>${testCase.id}</title><style>${chromeReset}${css}</style></head><body>${testCase.html}</body></html>`,
	};
}

async function measure(page) {
	return page.evaluate(() => {
		const round = (n) => Math.round(n * 100) / 100;
		const rectOf = (el) => {
			const r = el.getBoundingClientRect();
			return { x: round(r.x), y: round(r.y), right: round(r.right), bottom: round(r.bottom), width: round(r.width), height: round(r.height) };
		};
		const table = document.querySelector('table');
		const wrap = document.querySelector('.pc-list-table-wrap, .pc-type-analysis__table-wrap');
		const row = table?.querySelector('tbody tr');
		if (!table || !row || !wrap) {
			return { fatal: 'missing table, row, or wrap' };
		}
		const tableStyle = getComputedStyle(table);
		const rowStyle = getComputedStyle(row);
		const thead = table.querySelector('thead');
		const tbody = table.querySelector('tbody');
		const textOverflow = (el, box) => {
			const range = document.createRange();
			range.selectNodeContents(el);
			const rects = [...range.getClientRects()].filter((r) => r.width > 0 && r.height > 0);
			if (rects.length === 0) return { contentLeft: null, contentRight: null, horizontalOverflow: false };
			const left = Math.min(...rects.map((r) => r.left));
			const right = Math.max(...rects.map((r) => r.right));
			return {
				contentLeft: round(left),
				contentRight: round(right),
				horizontalOverflow: left < box.x - 1 || right > box.right + 1,
			};
		};
		const cells = [...row.children].filter((el) => /^(TD|TH)$/.test(el.tagName)).map((cell, index) => {
			const cs = getComputedStyle(cell);
			const before = getComputedStyle(cell, '::before');
			const cellRect = rectOf(cell);
			const descendants = [...cell.querySelectorAll('*')].filter((el) => {
				const s = getComputedStyle(el);
				const r = el.getBoundingClientRect();
				return s.display !== 'none' && s.visibility !== 'hidden' && r.width > 0 && r.height > 0 && !el.closest('.pc-sr-only, .sr-only, .hidden-visually');
			}).map((el) => {
				const r = rectOf(el);
				return {
					tag: el.tagName.toLowerCase(),
					className: typeof el.className === 'string' ? el.className : '',
					rect: r,
					outsideCell: r.x < cellRect.x - 1 || r.right > cellRect.right + 1,
					scrollWidth: el.scrollWidth,
					clientWidth: el.clientWidth,
					whiteSpace: getComputedStyle(el).whiteSpace,
					overflowWrap: getComputedStyle(el).overflowWrap,
					...textOverflow(el, r),
				};
			});
			const controls = [...cell.querySelectorAll('a.action-item, button.action-item, input, select, textarea')].map((el) => {
				const r = rectOf(el);
				return {
					tag: el.tagName.toLowerCase(),
					className: typeof el.className === 'string' ? el.className : '',
					rect: r,
					insideCell: r.x >= cellRect.x - 1 && r.right <= cellRect.right + 1,
					insideViewport: r.x >= -1 && r.right <= window.innerWidth + 1,
					accessibleName: (el.getAttribute('aria-label') || el.getAttribute('title') || el.textContent || '').trim(),
				};
			});
			return {
				index,
				tag: cell.tagName.toLowerCase(),
				className: cell.className,
				dataLabel: cell.getAttribute('data-label') || '',
				text: (cell.innerText || cell.textContent || '').trim().slice(0, 180),
				rect: cellRect,
				scrollWidth: cell.scrollWidth,
				clientWidth: cell.clientWidth,
				display: cs.display,
				whiteSpace: cs.whiteSpace,
				overflowWrap: cs.overflowWrap,
				wordBreak: cs.wordBreak,
				minWidth: cs.minWidth,
				maxWidth: cs.maxWidth,
				beforeContent: before.content,
				beforeDisplay: before.display,
				beforeWhiteSpace: before.whiteSpace,
				contentOverflow: cell.scrollWidth > cell.clientWidth + 1,
				descendantsOutside: descendants.filter((d) => d.outsideCell),
				descendantsWithHorizontalOverflow: descendants.filter((d) => d.horizontalOverflow),
				descendantCount: descendants.length,
				...textOverflow(cell, cellRect),
				controls,
			};
		});
		return {
			viewportWidth: window.innerWidth,
			documentClientWidth: document.documentElement.clientWidth,
			documentScrollWidth: document.documentElement.scrollWidth,
			bodyScrollWidth: document.body.scrollWidth,
			wrap: {
				className: wrap.className,
				rect: rectOf(wrap),
				clientWidth: wrap.clientWidth,
				scrollWidth: wrap.scrollWidth,
				overflowX: getComputedStyle(wrap).overflowX,
			},
			table: {
				className: table.className,
				display: tableStyle.display,
				rect: rectOf(table),
				clientWidth: table.clientWidth,
				scrollWidth: table.scrollWidth,
				minWidth: tableStyle.minWidth,
				maxWidth: tableStyle.maxWidth,
			},
			thead: thead ? { display: getComputedStyle(thead).display, position: getComputedStyle(thead).position, width: getComputedStyle(thead).width, height: getComputedStyle(thead).height } : null,
			tbody: tbody ? { display: getComputedStyle(tbody).display, rect: rectOf(tbody) } : null,
			row: {
				display: rowStyle.display,
				rect: rectOf(row),
				clientWidth: row.clientWidth,
				scrollWidth: row.scrollWidth,
				borderTopWidth: rowStyle.borderTopWidth,
				borderRadius: rowStyle.borderTopLeftRadius,
				backgroundColor: rowStyle.backgroundColor,
			},
			tfoot: (() => {
				const foot = table.querySelector('tfoot');
				if (!foot) return null;
				const footRow = foot.querySelector('tr');
				return {
					display: getComputedStyle(foot).display,
					rect: rectOf(foot),
					clientWidth: foot.clientWidth,
					scrollWidth: foot.scrollWidth,
					rowDisplay: footRow ? getComputedStyle(footRow).display : null,
					rowRect: footRow ? rectOf(footRow) : null,
				};
			})(),
			atomicValues: [...row.querySelectorAll('.time-entries-hours-value, .pc-type-analysis__num, .col-num, [data-label="Date"], [data-label="Effective from"]')].map((el) => {
				const range = document.createRange();
				range.selectNodeContents(el);
				return {
					className: typeof el.className === 'string' ? el.className : '',
					text: (el.textContent || '').trim(),
					lineFragments: [...range.getClientRects()].filter((r) => r.width > 0 && r.height > 0).length,
					rect: rectOf(el),
				};
			}),
			cells,
		};
	});
}

function validateMeasurement(testCase, width, m) {
	const failures = [];
	const mobile = width <= 768;
	const fail = (message) => failures.push(message);
	if (m.fatal) {
		fail(m.fatal);
		return failures;
	}
	if (m.documentScrollWidth > width + 1) fail(`document horizontal overflow: scrollWidth ${m.documentScrollWidth} > ${width}`);
	if (m.bodyScrollWidth > width + 1) fail(`body horizontal overflow: scrollWidth ${m.bodyScrollWidth} > ${width}`);
	if (mobile && m.wrap.scrollWidth > m.wrap.clientWidth + 1) fail(`table wrap intrinsic overflow on mobile: scrollWidth ${m.wrap.scrollWidth} > clientWidth ${m.wrap.clientWidth}`);
	if (m.row.scrollWidth > m.row.clientWidth + 1) fail(`row intrinsic overflow: scrollWidth ${m.row.scrollWidth} > clientWidth ${m.row.clientWidth}`);
	if (mobile) {
		if (m.table.display !== 'block') fail(`mobile table display ${m.table.display}, expected block`);
		if (m.tbody?.display !== 'block') fail(`mobile tbody display ${m.tbody?.display}, expected block`);
		if (m.row.display !== 'block') fail(`mobile row display ${m.row.display}, expected block`);
		if (Number.parseFloat(m.row.borderTopWidth) < 1 || Number.parseFloat(m.row.borderRadius) < 4) fail(`mobile row lacks truthful card chrome: border=${m.row.borderTopWidth}, radius=${m.row.borderRadius}`);
		for (const atomic of m.atomicValues || []) {
			if (atomic.lineFragments > 1) fail(`atomic numeric/date token split across ${atomic.lineFragments} lines: ${atomic.text}`);
		}
		if (!m.thead || m.thead.position !== 'absolute' || Number.parseFloat(m.thead.width) > 2) fail(`mobile thead is not accessibly collapsed: ${JSON.stringify(m.thead)}`);
		if (m.tfoot && (m.tfoot.display !== 'block' || m.tfoot.rowDisplay !== 'block')) fail(`mobile summary footer did not move to the card layout: ${JSON.stringify(m.tfoot)}`);
		if (m.tfoot && m.tfoot.scrollWidth > m.tfoot.clientWidth + 1) fail(`mobile summary footer intrinsic overflow: ${m.tfoot.scrollWidth} > ${m.tfoot.clientWidth}`);
	} else {
		if (m.table.display !== 'table') fail(`desktop table display ${m.table.display}, expected table`);
		if (m.row.display !== 'table-row') fail(`desktop row display ${m.row.display}, expected table-row`);
		if (m.tfoot && m.tfoot.display !== 'table-footer-group') fail(`desktop summary footer display ${m.tfoot.display}, expected table-footer-group`);
	}
	for (const cell of m.cells) {
		const label = `${testCase.id} cell ${cell.index} (${cell.className || cell.tag})`;
		if (!cell.dataLabel) fail(`${label}: missing data-label`);
		if (mobile) {
			if (!['flex', 'block'].includes(cell.display)) fail(`${label}: mobile display ${cell.display}`);
			if (cell.beforeContent === 'none' || cell.beforeContent === 'normal' || cell.beforeContent === '""') fail(`${label}: hidden or empty data-label pseudo content ${cell.beforeContent}`);
			if (cell.beforeDisplay === 'none') fail(`${label}: label pseudo is display:none`);
			if (cell.whiteSpace === 'nowrap') fail(`${label}: cell keeps nowrap`);
			if (cell.overflowWrap === 'anywhere') fail(`${label}: cell uses overflow-wrap:anywhere (per-letter breaking risk)`);
		} else if (!['table-cell', 'table-row'].includes(cell.display)) {
			fail(`${label}: desktop display ${cell.display}`);
		}
		if (cell.contentOverflow) fail(`${label}: content overflow scrollWidth ${cell.scrollWidth} > clientWidth ${cell.clientWidth}`);
		if (mobile && cell.horizontalOverflow && !cell.className.includes('type-cell')) fail(`${label}: anonymous text/content clipped or overflowing horizontally (content right ${cell.contentRight}, cell right ${cell.rect.right})`);
		if (mobile && cell.rect.right > width + 1) fail(`${label}: painted past viewport right=${cell.rect.right}`);
		if (mobile) {
			for (const d of cell.descendantsWithHorizontalOverflow) {
				if (!(d.className || '').includes('project-type-chip')) {
					fail(`${label}: descendant .${d.className || d.tag} clips/overflows its own inline content (content right ${d.contentRight}, element right ${d.rect.right})`);
				}
			}
			for (const d of cell.descendantsOutside) {
				fail(`${label}: descendant .${d.className || d.tag} outside cell (right ${d.rect.right}, cell right ${cell.rect.right})`);
			}
		}
		for (const control of cell.controls) {
			if (mobile && !control.insideViewport) fail(`${label}: control .${control.className} outside viewport`);
			if (mobile && !control.insideCell) fail(`${label}: control .${control.className} outside cell`);
			if (!control.accessibleName) fail(`${label}: control .${control.className} has no accessible name/title/text`);
			if ((control.className || '').includes('action-item') && (control.rect.width < 43.5 || control.rect.height < 43.5)) {
				fail(`${label}: action control below 44px touch floor (${control.rect.width}x${control.rect.height})`);
			}
		}
	}
	return failures;
}

fs.mkdirSync(outDir, { recursive: true });
fs.mkdirSync(path.join(outDir, 'screenshots'), { recursive: true });
fs.mkdirSync(path.join(outDir, 'fixtures'), { recursive: true });

const report = {
	artifact_type: 'responsive_table_cards_rendered_geometry',
	generated_at: new Date().toISOString(),
	app_root: appRoot,
	widths,
	visual_steady_state_override: ".section entry animation disabled after geometry measurement so PNGs show final painted state",
	cases: [],
	failures: [],
	source_files: cssEvidence([...new Set([...baseCss, ...cases.flatMap((c) => c.css), ...cases.map((c) => c.template)])]),
};
for (const item of report.source_files) {
	if (item.path.startsWith('templates/')) item.role = 'template';
	else item.role = 'css';
}

function chromiumExecutable() {
	if (process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE) return process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE;
	const expected = chromium.executablePath();
	if (fs.existsSync(expected)) return expected;
	const cache = path.join(process.env.HOME || '', '.cache', 'ms-playwright');
	const candidates = fs.existsSync(cache) ? fs.readdirSync(cache)
		.filter((name) => /^chromium_headless_shell-\d+$/.test(name))
		.sort((a, b) => Number(b.match(/\d+$/)[0]) - Number(a.match(/\d+$/)[0]))
		.map((name) => path.join(cache, name, 'chrome-headless-shell-linux64', 'chrome-headless-shell'))
		.filter((candidate) => fs.existsSync(candidate)) : [];
	if (candidates.length === 0) throw new Error(`Chromium executable not found; expected ${expected}`);
	return candidates[0];
}

const executablePath = chromiumExecutable();
report.chromium_executable = executablePath;
const browser = await chromium.launch({ headless: true, executablePath });
report.chromium_version = browser.version();
try {
	for (const testCase of cases) {
		const doc = buildDocument(testCase);
		fs.writeFileSync(path.join(outDir, 'fixtures', `${testCase.id}.html`), doc.html);
		const caseResult = { id: testCase.id, template: testCase.template, widths: {}, failures: [] };
		for (const width of widths) {
			const page = await browser.newPage({ viewport: { width, height: 1500 } });
			try {
				await page.setContent(doc.html, { waitUntil: 'load' });
				const measurement = await measure(page);
				const failures = validateMeasurement(testCase, width, measurement).map((message) => `${width}px: ${message}`);
				await page.addStyleTag({ content: '.section{animation:none!important}' });
				const screenshot = path.join('screenshots', `${testCase.id}-${width}px.png`);
				await page.screenshot({ path: path.join(outDir, screenshot), fullPage: true });
				caseResult.widths[String(width)] = { measurement, failures, screenshot };
				caseResult.failures.push(...failures);
			} finally {
				await page.close();
			}
		}
		report.cases.push(caseResult);
		report.failures.push(...caseResult.failures.map((message) => `${testCase.id}: ${message}`));
	}
} finally {
	await browser.close();
}

report.status = report.failures.length === 0 ? 'pass' : 'fail';
const jsonPath = path.join(outDir, 'rendered-geometry.json');
fs.writeFileSync(jsonPath, `${JSON.stringify(report, null, 2)}\n`);
console.log(`rendered geometry report: ${jsonPath}`);
console.log(`status: ${report.status}; cases=${report.cases.length}; widths=${widths.join(',')}; failures=${report.failures.length}`);
if (report.failures.length > 0) {
	console.log(report.failures.slice(0, 120).join('\n'));
	process.exit(1);
}
