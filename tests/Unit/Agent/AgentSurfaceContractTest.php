<?php
/** Synced from _shared/agent-auth — do not edit app-side. */

declare(strict_types=1);

namespace OCA\ProjectCheck\Tests\Unit\Agent;

use OCA\ProjectCheck\Controller\AgentManifestController;
use OCA\ProjectCheck\Controller\AgentTokenController;
use OCA\ProjectCheck\Controller\AgentWebhookController;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\Attribute\PublicPage;
use PHPUnit\Framework\TestCase;

/**
 * Attribute contract for the agent admin surfaces — the two failure
 * directions are equally fatal and equally silent:
 *
 *  - A token-admin method WITHOUT NoAdminRequired is killed by the
 *    framework's default admin gate before our access checks run —
 *    app admins (non-server-admin) can never reach it (NH-06 breaks).
 *  - A token-admin method WITH PublicPage/NoCSRFRequired would let an
 *    agent credential or a CSRF-less browser request mint/revoke tokens —
 *    session+CSRF is the whole point of this surface.
 *
 *  - The manifest endpoint MUST be PublicPage (agent clients never hold
 *    a session) and must authenticate manually inside show().
 */
final class AgentSurfaceContractTest extends TestCase
{
	/** @return list<string> */
	private function publicMethods(string $class): array
	{
		$own = [];
		foreach ((new \ReflectionClass($class))->getMethods(\ReflectionMethod::IS_PUBLIC) as $m) {
			if ($m->getDeclaringClass()->getName() === $class && !$m->isConstructor()) {
				$own[] = $m->getName();
			}
		}
		return $own;
	}

	private function hasAttr(\ReflectionMethod $m, string $attr): bool
	{
		return $m->getAttributes($attr) !== [];
	}

	/**
	 * Reflection attribute lookup by leaf name, independent of import correctness.
	 * getAttributes(NoCSRFRequired::class) alone cannot see the fatal wrong-namespace
	 * form `#[NoCSRFRequired]` inside a controller namespace — PHP resolves that text
	 * to a non-existent app-local attribute class and the framework never sees it.
	 */
	private function hasNoCsrfAttributeByAnyNamespace(\ReflectionMethod $m): bool
	{
		$leaf = substr(strrchr('\\' . NoCSRFRequired::class, '\\'), 1);
		foreach ($m->getAttributes() as $attribute) {
			$parts = explode('\\', $attribute->getName());
			if (strcasecmp((string)end($parts), $leaf) === 0) {
				return true;
			}
		}
		return false;
	}

	private function assertKeepsCsrfGate(\ReflectionMethod $m, string $label): void
	{
		$this->assertFalse(
			$this->hasNoCsrfAttributeByAnyNamespace($m),
			$label . ' must keep the framework CSRF gate; agent transport is OCS-APIRequest, '
			. 'not NoCSRFRequired (including an unimported wrong-namespace no-op).'
		);
	}

	public function testEveryTokenAdminMethodIsSessionSurface(): void
	{
		foreach ($this->publicMethods(AgentTokenController::class) as $name) {
			$m = new \ReflectionMethod(AgentTokenController::class, $name);
			$this->assertTrue(
				$this->hasAttr($m, NoAdminRequired::class),
				"AgentTokenController::$name must carry #[NoAdminRequired] — "
				. 'the framework default gate would 404 app admins before our canAdminister check runs.'
			);
			$this->assertFalse(
				$this->hasAttr($m, PublicPage::class),
				"AgentTokenController::$name must never be #[PublicPage] — session+CSRF only."
			);
			$this->assertKeepsCsrfGate($m, "AgentTokenController::$name");
		}
		$this->assertNotEmpty($this->publicMethods(AgentTokenController::class));
	}

	public function testEveryWebhookMethodKeepsCsrfGate(): void
	{
		foreach ($this->publicMethods(AgentWebhookController::class) as $name) {
			$m = new \ReflectionMethod(AgentWebhookController::class, $name);
			$this->assertKeepsCsrfGate($m, "AgentWebhookController::$name");
		}
		$this->assertNotEmpty($this->publicMethods(AgentWebhookController::class));
	}

	public function testManifestEndpointIsPublicPage(): void
	{
		$m = new \ReflectionMethod(AgentManifestController::class, 'show');
		$this->assertTrue($this->hasAttr($m, PublicPage::class),
			'manifest show() must be #[PublicPage] — agent tokens never create a session.');
		$this->assertTrue($this->hasAttr($m, NoAdminRequired::class));
	}

	public function testFormRowTextInputsFillColumnAndKeepTouchTarget(): void
	{
		$css = file_get_contents(dirname(__DIR__, 3) . '/css/agent-access.css');
		$this->assertIsString($css);
		$pattern = '/\.' . preg_quote('pc', '/') . '-form-row input\[type="password"\],\s*\.' . preg_quote('pc', '/') . '-form-row input\[type="text"\]\s*\{(?P<block>.*?)\n\}/s';
		$this->assertSame(1, preg_match($pattern, (string)$css, $matches), 'agent-access form-row input rule missing');
		$block = $matches['block'] ?? '';
		foreach ([
			'width: 100%;',
			'max-width: 100%;',
			'min-width: 0;',
			'box-sizing: border-box;',
			'min-height: 44px;',
		] as $declaration) {
			$this->assertStringContainsString(
				$declaration,
				$block,
				'agent mint/secret inputs must fill their form column and keep a 44px touch target; otherwise the NC core 130px pin survives.'
			);
		}
	}

	public function testDestructiveConfirmHeadingIsKindSpecific(): void
	{
		$template = file_get_contents(dirname(__DIR__, 3) . '/templates/parts/settings/agent.php');
		$js = file_get_contents(dirname(__DIR__, 3) . '/js/agent-access.js');
		$this->assertIsString($template);
		$this->assertIsString($js);

		$this->assertStringContainsString(
			'aria-labelledby="pc-agent-revoke-h"',
			$template,
			'agent destructive confirmation dialog must expose its heading as the accessible name.'
		);
		$this->assertStringContainsString(
			'id="pc-agent-revoke-h"',
			$template,
			'agent destructive confirmation heading anchor missing.'
		);
		$this->assertStringContainsString(
			"var revokeTitle = document.getElementById(prefix + '-agent-revoke-h');",
			$js,
			'askConfirm cannot parameterize the dialog accessible name unless it binds the heading element.'
		);
		$this->assertStringContainsString(
			'revokeTitle.textContent = confirmationTitle(kind);',
			$js,
			'askConfirm must update the visible/accessibility-tree heading for every destructive action kind before show().'
		);
		foreach (['Revoke token?', 'Rotate token?', 'Revoke webhook endpoint?'] as $copy) {
			$this->assertStringContainsString(
				"t('" . $copy . "')",
				$js,
				'missing kind-specific confirmation title ' . $copy
			);
		}
	}

}
