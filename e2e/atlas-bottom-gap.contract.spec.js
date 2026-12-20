// ATLAS_SHELL_BOTTOM_GAP_CONTRACT: shell bottom padding must survive
// overflowing content (shell_wrapper_shrink_bottom_gap).
const { test } = require('@playwright/test');
const { atlasShellBottomGapBody } = require('../../_shared/e2e/atlas-bottom-gap-contract.js');

test('ATLAS_SHELL_BOTTOM_GAP_CONTRACT', atlasShellBottomGapBody({
	test,
	appId: 'projectcheck',
	basePath: '/index.php/apps/projectcheck',
	main: '#pc-main-content',
}));
