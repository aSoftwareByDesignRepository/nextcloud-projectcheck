'use strict';

/**
 * Regression probe for js/common/index.js kernel wiring: the performance and
 * cache managers must be the real module exports, not typo'd legacy globals.
 */

const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const Module = require('node:module');
const babel = require('@babel/core');

const root = path.join(__dirname, '..', '..');
const commonDir = path.join(root, 'js', 'common');

function transform(filename) {
	const source = fs.readFileSync(filename, 'utf8');
	return babel.transformSync(source, {
		filename,
		babelrc: false,
		configFile: false,
		presets: [[require.resolve('@babel/preset-env'), { modules: 'commonjs', targets: { node: 'current' } }]],
	}).code;
}

function compile(filename) {
	const mod = new Module(filename, module);
	mod.filename = filename;
	mod.paths = Module._nodeModulePaths(path.dirname(filename));
	mod._compile(transform(filename), filename);
	return mod.exports;
}

function installDomHarness() {
	const originalDescriptors = {};
	for (const key of ['window', 'document', 'localStorage', 'sessionStorage']) {
		originalDescriptors[key] = Object.getOwnPropertyDescriptor(globalThis, key);
	}
	const defineGlobal = (key, value) => {
		Object.defineProperty(globalThis, key, { value, writable: true, configurable: true });
	};
	const listeners = {};
	const images = [
		{ attrs: {}, hasAttribute(name) { return name in this.attrs; }, setAttribute(name, value) { this.attrs[name] = value; } },
		{ attrs: { loading: 'eager' }, hasAttribute(name) { return name in this.attrs; }, setAttribute(name, value) { this.attrs[name] = value; } },
	];
	defineGlobal('window', {});
	defineGlobal('document', {
		addEventListener(type, callback) { listeners[type] = callback; },
		querySelectorAll(selector) { return selector === 'img' ? images : []; },
	});
	defineGlobal('localStorage', { getItem() { return null; }, setItem() {}, removeItem() {}, clear() {}, key() { return null; }, length: 0 });
	defineGlobal('sessionStorage', { getItem() { return null; }, setItem() {}, removeItem() {}, clear() {}, key() { return null; }, length: 0 });
	let intervals = 0;
	const originalSetInterval = global.setInterval;
	global.setInterval = () => {
		intervals += 1;
		return 1;
	};
	return {
		listeners,
		images,
		intervalCount: () => intervals,
		restore() {
		global.setInterval = originalSetInterval;
		for (const [key, descriptor] of Object.entries(originalDescriptors)) {
			if (descriptor) {
				Object.defineProperty(globalThis, key, descriptor);
			} else {
				delete globalThis[key];
			}
		}
	},
	};
}

test('common kernel initializes performance and cache through real module wiring', () => {
	const harness = installDomHarness();
	const performanceExports = compile(path.join(commonDir, 'performance.js'));
	const cacheExports = compile(path.join(commonDir, 'cache.js'));
	const indexFile = path.join(commonDir, 'index.js');
	const originalLoad = Module._load;
	let windowCacheManager;
	try {
		Module._load = function load(request, parent, isMain) {
			if (parent && parent.filename === indexFile) {
				if (request === './performance.js') {
					return performanceExports;
				}
				if (request === './cache.js') {
					return cacheExports;
				}
				if (['./utils.js', './layout.js', './components.js', './theme.js', './validation.js', './messaging.js'].includes(request)) {
					return {};
				}
			}
			return originalLoad.call(this, request, parent, isMain);
		};

		compile(indexFile);
		assert.equal(typeof harness.listeners.DOMContentLoaded, 'function');
		harness.listeners.DOMContentLoaded();
		windowCacheManager = global.window.cacheManager;
	} finally {
		Module._load = originalLoad;
		harness.restore();
	}

	assert.equal(harness.images[0].attrs.loading, 'lazy');
	assert.equal(harness.images[0].attrs.decoding, 'async');
	assert.equal(harness.images[1].attrs.loading, 'eager');
	assert.equal(harness.images[1].attrs.decoding, 'async');
	assert.equal(harness.intervalCount(), 1, 'cache init must stay idempotent instead of installing duplicate sweep timers');
	assert.ok(cacheExports.cacheManager, 'cache module must export the initialized singleton');
	assert.equal(windowCacheManager, cacheExports.cacheManager);
});
