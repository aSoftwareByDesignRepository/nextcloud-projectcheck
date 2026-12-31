<?php

declare(strict_types=1);

/**
 * Application class for the projectcheck app
 *
 * @copyright Copyright (c) 2024, Nextcloud GmbH
 * @license AGPL-3.0-or-later
 */

namespace OCA\ProjectCheck\AppInfo;

use OC\Security\CSP\ContentSecurityPolicyNonceManager;
use OCA\ProjectCheck\Repair\BackupBeforeUpdate;
use OCA\ProjectCheck\Repair\EnsureProjectCheckSchema;
use OCA\ProjectCheck\Repair\UninstallDropTables;
use OCA\ProjectCheck\Repair\EnsureAgentTables;
use OCA\ProjectCheck\Repair\UninstallAgentTables;
use OCA\ProjectCheck\Service\InstanceBrandService;
use OCA\ProjectCheck\Service\UpgradeBackupService;
use OCA\ProjectCheck\Support\NavGate;
use OCP\AppFramework\App;
use OCP\AppFramework\Bootstrap\IBootContext;
use OCP\AppFramework\Bootstrap\IBootstrap;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use OCP\AppFramework\Http\Events\BeforeTemplateRenderedEvent;
use OCP\App\IAppManager;
use OCP\Files\IRootFolder;
use OCP\IConfig;
use OCP\IDBConnection;
use OCP\Lock\ILockingProvider;
use OCP\User\Events\UserDeletedEvent;
use OCP\L10N\IFactory;
use OCP\Util;
use OCA\ProjectCheck\Repair\VerifyDeployedTree;

/**
 * Class Application
 *
 * @package OCA\ProjectCheck
 */
class Application extends App implements IBootstrap
{
	public const APP_ID = 'projectcheck';

	public function __construct()
	{
		parent::__construct(self::APP_ID);
	}

	/**
	 * Register the app
	 */
	public function register(IRegistrationContext $context): void
	{
		$context->registerService(VerifyDeployedTree::class, function ($c): VerifyDeployedTree {
			return new VerifyDeployedTree();
		});
		$context->registerNotifierService(\OCA\ProjectCheck\Notification\Notifier::class);

		$context->registerService(
			\OCA\ProjectCheck\Service\AccessControlService::class,
			function ($c) {
				return new \OCA\ProjectCheck\Service\AccessControlService(
					$c->query(\OCP\IConfig::class),
					$c->query(\OCP\IGroupManager::class),
					$c->query(\OCP\IUserManager::class),
					$c->query(\Psr\Log\LoggerInterface::class)
				);
			}
		);
		$context->registerService(InstanceBrandService::class, function ($c) {
			return new InstanceBrandService($c->query(\OCP\IConfig::class));
		});
		$context->registerService(\OCA\ProjectCheck\Middleware\AppAccessMiddleware::class, function ($c) {
			return new \OCA\ProjectCheck\Middleware\AppAccessMiddleware(
				$c->query(\OCP\IUserSession::class),
				$c->query(\OCA\ProjectCheck\Service\AccessControlService::class),
				$c->query(\OCP\IRequest::class),
				$c->query(\OCP\IURLGenerator::class),
				$c->query(\OCP\L10N\IFactory::class),
				$c->query(\Psr\Log\LoggerInterface::class),
				$c->query(InstanceBrandService::class)
			);
		});
		$context->registerService(\OCA\ProjectCheck\Service\SchemaGuardService::class, function ($c) {
			return new \OCA\ProjectCheck\Service\SchemaGuardService(
				$c->query(\OCP\IDBConnection::class),
				$c->query(\OCP\IConfig::class),
				$c->query(\Psr\Log\LoggerInterface::class),
				$c->query(\OCP\Lock\ILockingProvider::class),
			);
		});
		$context->registerService(\OCA\ProjectCheck\Middleware\SchemaGuardMiddleware::class, function ($c) {
			return new \OCA\ProjectCheck\Middleware\SchemaGuardMiddleware(
				$c->query(\OCA\ProjectCheck\Service\SchemaGuardService::class),
				$c->query(\OCP\IRequest::class),
				$c->query(\OCP\L10N\IFactory::class),
				$c->query(\OCP\IURLGenerator::class),
				$c->query(\OCA\ProjectCheck\Service\CSPService::class),
				$c->query(\Psr\Log\LoggerInterface::class)
			);
		});
		$context->registerMiddleware(\OCA\ProjectCheck\Middleware\SchemaGuardMiddleware::class);
		$context->registerMiddleware(\OCA\ProjectCheck\Middleware\AppAccessMiddleware::class);

		// _shared/agent-auth pack — scoped AI-agent tokens (suite MCP contract)
		$context->registerService(\OCA\ProjectCheck\Agent\AgentManifest::class, function ($c) {
			return new \OCA\ProjectCheck\Agent\AgentManifest(
				'projectcheck',
				\dirname(__DIR__, 2) . '/appinfo/agent-manifest.json'
			);
		});
		$context->registerService(\OCA\ProjectCheck\Agent\AgentSeatGate::class, function ($c) {
			return new \OCA\ProjectCheck\Agent\ProjectCheckAgentSeatGate(
				$c->query(\OCA\ProjectCheck\Service\LicenseService::class)
			);
		});
		$context->registerService(\OCA\ProjectCheck\Agent\AgentAccessGate::class, function ($c) {
			return new \OCA\ProjectCheck\Agent\ProjectCheckAgentAccessGate(
				$c->query(\OCA\ProjectCheck\Service\AccessControlService::class),
				$c->query(\OCP\IGroupManager::class)
			);
		});
		$context->registerService(\OCA\ProjectCheck\Middleware\AgentAuthMiddleware::class, function ($c) {
			return new \OCA\ProjectCheck\Middleware\AgentAuthMiddleware(
				$c->query(\OCP\IRequest::class),
				$c->query(\OCA\ProjectCheck\Agent\AgentContext::class),
				$c->query(\OCA\ProjectCheck\Agent\AgentTokenService::class),
				$c->query(\OCA\ProjectCheck\Agent\AgentManifest::class),
				$c->query(\OCA\ProjectCheck\Agent\AgentSeatGate::class),
				$c->query(\OCA\ProjectCheck\Agent\AgentAuditMapper::class),
				$c->query(\Psr\Log\LoggerInterface::class),
				'projectcheck',
				$c->query(\OCA\ProjectCheck\Agent\AgentWebhookDispatcher::class),
				$c->query(\OCA\ProjectCheck\Agent\AgentAccessGate::class),
				$c->query(\OCP\L10N\IFactory::class),
			);
		});
		$context->registerMiddleware(\OCA\ProjectCheck\Middleware\AgentAuthMiddleware::class);

		$context->registerService(\OCA\ProjectCheck\Db\EmployeeHourlyRateMapper::class, function ($c) {
			return new \OCA\ProjectCheck\Db\EmployeeHourlyRateMapper($c->query(\OCP\IDBConnection::class));
		});
		$context->registerService(\OCA\ProjectCheck\Db\ProjectMemberHourlyRateMapper::class, function ($c) {
			return new \OCA\ProjectCheck\Db\ProjectMemberHourlyRateMapper($c->query(\OCP\IDBConnection::class));
		});
		$context->registerService(\OCA\ProjectCheck\Service\EmployeeHourlyRateService::class, function ($c) {
			return new \OCA\ProjectCheck\Service\EmployeeHourlyRateService(
				$c->query(\OCA\ProjectCheck\Db\EmployeeHourlyRateMapper::class),
				$c->query(\OCA\ProjectCheck\Service\AccessControlService::class),
				$c->query(\OCP\IUserManager::class),
				$c->query(\OCP\L10N\IFactory::class)->get(self::APP_ID),
				$c->query(\Psr\Log\LoggerInterface::class)
			);
		});
		$context->registerService(\OCA\ProjectCheck\Service\ProjectMemberHourlyRateService::class, function ($c) {
			return new \OCA\ProjectCheck\Service\ProjectMemberHourlyRateService(
				$c->query(\OCA\ProjectCheck\Db\ProjectMemberHourlyRateMapper::class),
				$c->query(\OCP\IDBConnection::class),
				$c->query(\OCP\L10N\IFactory::class)->get(self::APP_ID),
				$c->query(\Psr\Log\LoggerInterface::class)
			);
		});
		$context->registerService(\OCA\ProjectCheck\Service\HourlyRateService::class, function ($c) {
			return new \OCA\ProjectCheck\Service\HourlyRateService(
				$c->query(\OCA\ProjectCheck\Db\ProjectMapper::class),
				$c->query(\OCA\ProjectCheck\Service\ProjectService::class),
				$c->query(\OCA\ProjectCheck\Service\EmployeeHourlyRateService::class),
				$c->query(\OCA\ProjectCheck\Service\ProjectMemberHourlyRateService::class),
				$c->query(\OCP\L10N\IFactory::class)->get(self::APP_ID)
			);
		});

		// Register services
		$context->registerService('ProjectService', function ($c) {
			return new \OCA\ProjectCheck\Service\ProjectService(
				$c->query(\OCP\IDBConnection::class),
				$c->query(\OCP\IUserSession::class),
				$c->query(\OCP\IUserManager::class),
				$c->query(\OCP\IConfig::class),
				$c->query(\OCP\IGroupManager::class),
				$c->query(\OCA\ProjectCheck\Db\ProjectMapper::class),
				$c->query(\OCA\ProjectCheck\Service\BudgetService::class),
				$c->query(\OCA\ProjectCheck\Service\AccessControlService::class),
				$c->query(\OCA\ProjectCheck\Service\ProjectMemberHourlyRateService::class)
			);
		});

		$context->registerService('CustomerService', function ($c) {
			return new \OCA\ProjectCheck\Service\CustomerService(
				$c->query(\OCA\ProjectCheck\Db\CustomerMapper::class),
				$c->query('ProjectService'),
				$c->query(\OCA\ProjectCheck\Db\TimeEntryMapper::class),
				$c->query(\OCA\ProjectCheck\Service\AccessControlService::class)
			);
		});

		$context->registerService('TimeEntryService', function ($c) {
			return new \OCA\ProjectCheck\Service\TimeEntryService(
				$c->query(\OCA\ProjectCheck\Db\TimeEntryMapper::class),
				$c->query(\OCA\ProjectCheck\Db\ProjectMapper::class),
				$c->query('ProjectService'),
				$c->query(\OCA\ProjectCheck\Service\HourlyRateService::class),
				$c->query(\OCP\L10N\IFactory::class)->get(self::APP_ID),
				$c->query(\OCP\IDBConnection::class),
				$c->query(\OCA\ProjectCheck\Service\ProjectSettlementCounterService::class)
			);
		});

		$context->registerService(\OCA\ProjectCheck\Service\ProjectSettlementCounterService::class, function ($c) {
			return new \OCA\ProjectCheck\Service\ProjectSettlementCounterService(
				$c->query(\OCP\IDBConnection::class)
			);
		});

		$context->registerService(\OCA\ProjectCheck\Service\ProjectSettlementService::class, function ($c) {
			return new \OCA\ProjectCheck\Service\ProjectSettlementService(
				$c->query(\OCA\ProjectCheck\Service\ProjectService::class),
				$c->query(\OCA\ProjectCheck\Service\TimeEntryBillingService::class),
				$c->query(\OCA\ProjectCheck\Service\ProjectSettlementCounterService::class),
				$c->query(\OCP\L10N\IFactory::class)->get(self::APP_ID)
			);
		});

		$context->registerService(\OCA\ProjectCheck\Service\CustomerSettlementService::class, function ($c) {
			return new \OCA\ProjectCheck\Service\CustomerSettlementService(
				$c->query(\OCP\IDBConnection::class),
				$c->query(\OCA\ProjectCheck\Service\ProjectService::class)
			);
		});

		$context->registerService(\OCA\ProjectCheck\Service\NotificationService::class, function ($c) {
			return new \OCA\ProjectCheck\Service\NotificationService(
				$c->query(\OCP\Notification\IManager::class),
				$c->query(\OCA\ProjectCheck\Service\ProjectService::class),
				$c->query(\Psr\Log\LoggerInterface::class),
			);
		});

		$context->registerService(\OCA\ProjectCheck\Service\TimeEntryBillingService::class, function ($c) {
			return new \OCA\ProjectCheck\Service\TimeEntryBillingService(
				$c->query(\OCA\ProjectCheck\Db\TimeEntryMapper::class),
				$c->query(\OCA\ProjectCheck\Service\ProjectService::class),
				$c->query(\OCA\ProjectCheck\Service\ProjectSettlementCounterService::class),
				$c->query(\OCP\IDBConnection::class),
				$c->query(\OCA\ProjectCheck\Service\ActivityService::class),
				$c->query(\OCP\IConfig::class),
				$c->query(\OCP\ICacheFactory::class),
				$c->query(\OCP\L10N\IFactory::class)->get(self::APP_ID),
				$c->query(\Psr\Log\LoggerInterface::class),
				$c->query(\OCA\ProjectCheck\Service\NotificationService::class),
			);
		});

		// Trusted-app settlement handshake for the invoicing app (server-side only).
		$context->registerService(\OCA\ProjectCheck\Public\SettlementReadFacade::class, function ($c) {
			return new \OCA\ProjectCheck\Public\SettlementReadFacade(
				$c->query(\OCA\ProjectCheck\Db\TimeEntryMapper::class),
				$c->query(\OCA\ProjectCheck\Service\ProjectService::class),
				$c->query(\OCA\ProjectCheck\Service\CustomerService::class),
				$c->query(\OCA\ProjectCheck\Service\ProjectSettlementService::class),
				$c->query(\OCA\ProjectCheck\Service\LocaleFormatService::class),
				$c->query(\OCP\App\IAppManager::class),
			);
		});
		$context->registerService(\OCA\ProjectCheck\Facade\CrmCustomerReadFacade::class, function ($c) {
			return new \OCA\ProjectCheck\Facade\CrmCustomerReadFacade(
				$c->query(\OCA\ProjectCheck\Service\CustomerService::class),
				$c->query(\OCA\ProjectCheck\Service\ProjectService::class),
			);
		});
		// CustomerCheck write-link (CHECK-SUITE FC-PC-WRITE) — server-side only.
		$context->registerService(\OCA\ProjectCheck\Public\CrmCustomerWriteFacade::class, function ($c) {
			return new \OCA\ProjectCheck\Public\CrmCustomerWriteFacade(
				$c->query(\OCA\ProjectCheck\Service\CustomerService::class),
				$c->query(\OCA\ProjectCheck\Service\ProjectService::class),
				$c->query(\OCA\ProjectCheck\Db\CustomerMapper::class),
			);
		});
		$context->registerService(\OCA\ProjectCheck\Public\SettlementWriteFacade::class, function ($c) {
			return new \OCA\ProjectCheck\Public\SettlementWriteFacade(
				$c->query(\OCA\ProjectCheck\Service\TimeEntryBillingService::class),
				$c->query(\OCA\ProjectCheck\Db\TimeEntryMapper::class),
			);
		});

		// Trusted-app time capture handshakes (server-side only). The write facade
		// delegates content writes to TimeEntryService; direct mapper access here is
		// limited to identity lookup/reconciliation.
		$context->registerService(\OCA\ProjectCheck\Public\ProjectTimeReadFacade::class, function ($c) {
			return new \OCA\ProjectCheck\Public\ProjectTimeReadFacade(
				$c->query(\OCA\ProjectCheck\Db\TimeEntryMapper::class),
				$c->query('ProjectService'),
			);
		});
		$context->registerService(\OCA\ProjectCheck\Public\ProjectTimeWriteFacade::class, function ($c) {
			return new \OCA\ProjectCheck\Public\ProjectTimeWriteFacade(
				$c->query(\OCA\ProjectCheck\Db\TimeEntryMapper::class),
				$c->query('TimeEntryService'),
			);
		});

		$context->registerService('BudgetService', function ($c) {
			return new \OCA\ProjectCheck\Service\BudgetService(
				$c->query(\OCA\ProjectCheck\Db\TimeEntryMapper::class),
				$c->query(\OCP\IConfig::class),
				$c->query(\Psr\Log\LoggerInterface::class),
				$c->query(\OCP\L10N\IFactory::class)->get(self::APP_ID),
				$c->query(\OCA\ProjectCheck\Service\LocaleFormatService::class),
				self::APP_ID
			);
		});

		$context->registerService('ProjectMemberService', function ($c) {
			return new \OCA\ProjectCheck\Service\ProjectMemberService(
				$c->query(\OCP\IDBConnection::class),
				$c->query(\OCA\ProjectCheck\Db\ProjectMapper::class),
				$c->query(\OCA\ProjectCheck\Db\TimeEntryMapper::class)
			);
		});

		// Register ProjectMemberService with its class name for auto-wiring
		$context->registerService(\OCA\ProjectCheck\Service\ProjectMemberService::class, function ($c) {
			return $c->query('ProjectMemberService');
		});

		$context->registerService('DeletionService', function ($c) {
			return new \OCA\ProjectCheck\Service\DeletionService(
				$c->query(\OCP\IDBConnection::class),
				$c->query(\OCA\ProjectCheck\Db\CustomerMapper::class),
				$c->query(\OCA\ProjectCheck\Db\TimeEntryMapper::class),
				$c->query(\OCA\ProjectCheck\Db\ProjectMapper::class),
				$c->query('ProjectService'),
				$c->query('ProjectMemberService')
			);
		});

		// Register DeletionService with its class name for auto-wiring
		$context->registerService(\OCA\ProjectCheck\Service\DeletionService::class, function ($c) {
			return $c->query('DeletionService');
		});

		$context->registerService('ActivityService', function ($c) {
			return new \OCA\ProjectCheck\Service\ActivityService(
				$c->query(\OCP\Activity\IManager::class),
				$c->query(\Psr\Log\LoggerInterface::class)
			);
		});

		// Register ActivityService with its class name for auto-wiring
		$context->registerService(\OCA\ProjectCheck\Service\ActivityService::class, function ($c) {
			return $c->query('ActivityService');
		});

		// Register ProjectFile mapper and service (ProjectCheck namespace)
		$context->registerService(\OCA\ProjectCheck\Db\ProjectFileMapper::class, function ($c) {
			return new \OCA\ProjectCheck\Db\ProjectFileMapper(
				$c->query(\OCP\IDBConnection::class)
			);
		});

		$context->registerService(\OCA\ProjectCheck\Service\ProjectFileService::class, function ($c) {
			return new \OCA\ProjectCheck\Service\ProjectFileService(
				$c->query(\OCA\ProjectCheck\Db\ProjectFileMapper::class),
				$c->query(\OCA\ProjectCheck\Service\ProjectService::class),
				$c->query(\OCP\Files\AppData\IAppDataFactory::class),
				$c->query(\OCP\IUserSession::class),
				$c->query(\Psr\Log\LoggerInterface::class)
			);
		});

		// CSPService requires ContentSecurityPolicyNonceManager (server container). Never use new CSPService() with no args.
		$context->registerService(\OCA\ProjectCheck\Service\CSPService::class, function ($c) {
			return new \OCA\ProjectCheck\Service\CSPService(
				$c->query(ContentSecurityPolicyNonceManager::class)
			);
		});
		$context->registerService(\OCA\ProjectCheck\Service\DefaultRequestTokenService::class, function ($c) {
			return new \OCA\ProjectCheck\Service\DefaultRequestTokenService(
				$c->query(\OC\Security\CSRF\CsrfTokenManager::class)
			);
		});
		$context->registerService(
			\OCA\ProjectCheck\Service\IRequestTokenProvider::class,
			fn ($c) => $c->query(\OCA\ProjectCheck\Service\DefaultRequestTokenService::class)
		);

		// Register DateFormatService
		$context->registerService(\OCA\ProjectCheck\Service\DateFormatService::class, function ($c) {
			return new \OCA\ProjectCheck\Service\DateFormatService(
				$c->query(\OCP\IConfig::class),
				$c->query(\OCP\IUserSession::class)
			);
		});

		// Register LocaleFormatService (audit ref. AUDIT-FINDINGS B10/H28).
		$context->registerService(\OCA\ProjectCheck\Service\LocaleFormatService::class, function ($c) {
			return new \OCA\ProjectCheck\Service\LocaleFormatService(
				$c->query(\OCP\IConfig::class),
				$c->query(\OCP\L10N\IFactory::class),
				$c->query(\OCP\IUserSession::class)
			);
		});

		$context->registerService(\OCA\ProjectCheck\Service\JsL10nCatalogBuilder::class, function ($c) {
			return new \OCA\ProjectCheck\Service\JsL10nCatalogBuilder(
				$c->query(\OCP\L10N\IFactory::class),
				$c->query(\OCP\App\IAppManager::class)
			);
		});

		// Register BudgetAlertService
		$context->registerService(\OCA\ProjectCheck\Service\BudgetAlertService::class, function ($c) {
			return new \OCA\ProjectCheck\Service\BudgetAlertService(
				$c->query(\OCP\IConfig::class),
				$c->query(\OCP\IUserSession::class),
				$c->query(\OCP\Notification\IManager::class),
				$c->query(\OCP\IUserManager::class),
				$c->query(\Psr\Log\LoggerInterface::class),
				$c->query(\OCA\ProjectCheck\Service\ProjectService::class),
				$c->query(\OCA\ProjectCheck\Service\BudgetService::class),
				$c->query(\OCP\L10N\IFactory::class)->get(self::APP_ID),
			);
		});

		// Register BudgetService with class name for auto-wiring
		$context->registerService(\OCA\ProjectCheck\Service\BudgetService::class, function ($c) {
			return $c->query('BudgetService');
		});

		// Register TimeEntryService with class name for auto-wiring
		$context->registerService(\OCA\ProjectCheck\Service\TimeEntryService::class, function ($c) {
			return $c->query('TimeEntryService');
		});

		// Register ProjectService with class name for auto-wiring
		$context->registerService(\OCA\ProjectCheck\Service\ProjectService::class, function ($c) {
			return $c->query('ProjectService');
		});

		// Register CustomerService with class name for auto-wiring
		$context->registerService(\OCA\ProjectCheck\Service\CustomerService::class, function ($c) {
			return $c->query('CustomerService');
		});

		// Register TimeEntryController explicitly (ensures DI build)
		$context->registerService(\OCA\ProjectCheck\Service\ListExportService::class, function ($c) {
			return new \OCA\ProjectCheck\Service\ListExportService(
				$c->query(\OCP\IConfig::class),
				self::APP_ID
			);
		});

		$context->registerService(\OCA\ProjectCheck\Controller\TimeEntryController::class, function ($c) {
			return new \OCA\ProjectCheck\Controller\TimeEntryController(
				$c->query('appName'),
				$c->query(\OCP\IRequest::class),
				$c->query(\OCP\IUserSession::class),
				$c->query(\OCA\ProjectCheck\Service\TimeEntryService::class),
				$c->query(\OCA\ProjectCheck\Service\ProjectService::class),
				$c->query(\OCA\ProjectCheck\Service\CustomerService::class),
				$c->query(\OCA\ProjectCheck\Service\BudgetService::class),
				$c->query(\OCP\IURLGenerator::class),
				$c->query(\OCP\IConfig::class),
				$c->query(\OCA\ProjectCheck\Service\DateFormatService::class),
				$c->query(\OCA\ProjectCheck\Service\DeletionService::class),
				$c->query(\OCA\ProjectCheck\Service\ActivityService::class),
				$c->query(\OCA\ProjectCheck\Service\CSPService::class),
				$c->query(\OCP\L10N\IFactory::class)->get(self::APP_ID),
				$c->query(\Psr\Log\LoggerInterface::class),
				$c->query(\OCA\ProjectCheck\Service\ListExportService::class),
				$c->query(\OCA\ProjectCheck\Service\TimeEntryBillingService::class)
			);
		});

		// Alias for legacy mis-cased controller resolution (string name on
		// purpose: no such class exists — a ::class literal would only produce
		// this same string but looks like a resolvable reference).
		$context->registerService('OCA\\ProjectCheck\\Controller\\TimeentryController', function ($c) {
			return $c->query(\OCA\ProjectCheck\Controller\TimeEntryController::class);
		});

		$context->registerService(\OCA\ProjectCheck\Controller\SettlementController::class, function ($c) {
			return new \OCA\ProjectCheck\Controller\SettlementController(
				$c->query('appName'),
				$c->query(\OCP\IRequest::class),
				$c->query(\OCP\IUserSession::class),
				$c->query(\OCA\ProjectCheck\Service\TimeEntryBillingService::class),
				$c->query(\OCA\ProjectCheck\Service\ProjectSettlementService::class),
				$c->query(\OCP\L10N\IFactory::class)->get(self::APP_ID),
				$c->query(\Psr\Log\LoggerInterface::class)
			);
		});

		// Register mappers
		$context->registerService(\OCA\ProjectCheck\Db\ProjectMapper::class, function ($c) {
			return new \OCA\ProjectCheck\Db\ProjectMapper(
				$c->query(\OCP\IDBConnection::class)
			);
		});

		$context->registerService(\OCA\ProjectCheck\Db\CustomerMapper::class, function ($c) {
			return new \OCA\ProjectCheck\Db\CustomerMapper(
				$c->query(\OCP\IDBConnection::class)
			);
		});

		$context->registerService(\OCA\ProjectCheck\Db\TimeEntryMapper::class, function ($c) {
			return new \OCA\ProjectCheck\Db\TimeEntryMapper(
				$c->query(\OCP\IDBConnection::class)
			);
		});

		$context->registerService(\OCA\ProjectCheck\Db\UserAccountSnapshotMapper::class, function ($c) {
			return new \OCA\ProjectCheck\Db\UserAccountSnapshotMapper(
				$c->query(\OCP\IDBConnection::class)
			);
		});

		$context->registerService(\OCA\ProjectCheck\Controller\AppConfigController::class, function ($c) {
			return new \OCA\ProjectCheck\Controller\AppConfigController(
				$c->query('appName'),
				$c->query(\OCP\IRequest::class),
				$c->query(\OCP\IUserSession::class),
				$c->query(\OCA\ProjectCheck\Service\AccessControlService::class),
				$c->query(\OCP\IConfig::class),
				$c->query(\OCP\IURLGenerator::class),
				$c->query(\OCP\L10N\IFactory::class),
				$c->query(\Psr\Log\LoggerInterface::class),
				$c->query(\OCP\EventDispatcher\IEventDispatcher::class),
				$c->query(\OCA\ProjectCheck\Service\ProjectService::class),
				$c->query(\OCA\ProjectCheck\Service\CustomerService::class),
				$c->query(\OCA\ProjectCheck\Service\TimeEntryService::class),
				$c->query(\OCP\IUserManager::class),
				$c->query(\OCP\IGroupManager::class),
				$c->query(\OCA\ProjectCheck\Service\CSPService::class),
				$c->query(\OCA\ProjectCheck\Service\LicenseService::class),
				$c->query(\OCA\ProjectCheck\Service\SettingsSectionCatalog::class),
				$c->query(\OCA\ProjectCheck\ConfigTransfer\TransferReceiptStore::class),
				$c->query(\OCA\ProjectCheck\Agent\AgentSettingsPayload::class),
			);
		});

		// Register controllers
		$context->registerService(\OCA\ProjectCheck\Controller\ProjectMemberController::class, function ($c) {
			return new \OCA\ProjectCheck\Controller\ProjectMemberController(
				$c->query('appName'),
				$c->query(\OCP\IRequest::class),
				$c->query(\OCP\IUserSession::class),
				$c->query('ProjectMemberService'),
				$c->query(\OCA\ProjectCheck\Service\ProjectService::class),
				$c->query('DeletionService'),
				$c->query('ActivityService'),
				$c->query(\OCA\ProjectCheck\Service\CSPService::class),
				$c->query(\OCP\L10N\IFactory::class)->get(self::APP_ID)
			);
		});

		// Register capabilities
		$context->registerCapability(\OCA\ProjectCheck\Capabilities::class);

		$context->registerService(\OCA\ProjectCheck\Service\AppIconService::class, function ($c) {
			return new \OCA\ProjectCheck\Service\AppIconService(
				$c->query(\OCP\IURLGenerator::class),
				$c->query(\OCP\App\IAppManager::class),
			);
		});

		$context->registerService(\OCA\ProjectCheck\Dashboard\ProjectWidget::class, function ($c) {
			return new \OCA\ProjectCheck\Dashboard\ProjectWidget(
				$c->query(\OCP\L10N\IFactory::class)->get(self::APP_ID),
				$c->query(\OCP\IURLGenerator::class),
				$c->query(\OCP\IUserSession::class),
				$c->query(\OCA\ProjectCheck\Service\ProjectService::class),
				$c->query(\OCA\ProjectCheck\Service\AccessControlService::class),
				$c->query(\OCA\ProjectCheck\Service\BudgetService::class),
				$c->query(\OCA\ProjectCheck\Service\SchemaGuardService::class),
				$c->query(\OCA\ProjectCheck\Service\AppIconService::class),
				$c->query(\Psr\Log\LoggerInterface::class),
			);
		});

		$context->registerDashboardWidget(\OCA\ProjectCheck\Dashboard\ProjectWidget::class);

		$context->registerSearchProvider(\OCA\ProjectCheck\Search\ProjectSearchProvider::class);

		$context->registerService(UpgradeBackupService::class, function ($c): UpgradeBackupService {
			return new UpgradeBackupService(
				$c->query(IDBConnection::class),
				$c->query(IConfig::class),
				$c->query(IRootFolder::class),
				$c->query(IAppManager::class),
				$c->query(ILockingProvider::class),
				$c->query(\Psr\Log\LoggerInterface::class),
			);
		});

		$context->registerService(\OCA\ProjectCheck\Db\LicenseStateMapper::class, function ($c) {
			return new \OCA\ProjectCheck\Db\LicenseStateMapper($c->query(IDBConnection::class));
		});
		$context->registerService(\OCA\ProjectCheck\Db\MobileSeatMapper::class, function ($c) {
			return new \OCA\ProjectCheck\Db\MobileSeatMapper($c->query(IDBConnection::class));
		});
		$context->registerService(\OCA\ProjectCheck\Service\LicenseService::class, function ($c) {
			return new \OCA\ProjectCheck\Service\LicenseService(
				$c->query(IDBConnection::class),
				$c->query(\OCA\ProjectCheck\Db\LicenseStateMapper::class),
				$c->query(\OCA\ProjectCheck\Db\MobileSeatMapper::class),
				$c->query(\OCP\AppFramework\Utility\ITimeFactory::class),
				$c->query(\OCP\IUserManager::class),
				$c->query(ILockingProvider::class),
				$c->query(\Psr\Log\LoggerInterface::class),
			);
		});
		$context->registerService(\OCA\ProjectCheck\Controller\LicenseController::class, function ($c) {
			return new \OCA\ProjectCheck\Controller\LicenseController(
				$c->query('appName'),
				$c->query(\OCP\IRequest::class),
				$c->query(\OCA\ProjectCheck\Service\AccessControlService::class),
				$c->query(\OCA\ProjectCheck\Service\LicenseService::class),
				$c->query(\OCP\IUserSession::class),
			);
		});
		$context->registerService(\OCA\ProjectCheck\Service\MobileGateService::class, function ($c) {
			return new \OCA\ProjectCheck\Service\MobileGateService(
				$c->query(\OCA\ProjectCheck\Service\LicenseService::class),
			);
		});
		$context->registerService(\OCA\ProjectCheck\Db\MobileIdempotencyMapper::class, function ($c) {
			return new \OCA\ProjectCheck\Db\MobileIdempotencyMapper($c->query(IDBConnection::class));
		});
		$context->registerService(\OCA\ProjectCheck\Service\MobileBookingService::class, function ($c) {
			return new \OCA\ProjectCheck\Service\MobileBookingService(
				$c->query(\OCA\ProjectCheck\Service\ProjectService::class),
				$c->query(\OCA\ProjectCheck\Service\TimeEntryService::class),
				$c->query(\OCA\ProjectCheck\Service\HourlyRateService::class),
				$c->query(\OCP\L10N\IFactory::class)->get(self::APP_ID),
				$c->query(\OCA\ProjectCheck\Db\MobileIdempotencyMapper::class),
				$c->query(\OCP\AppFramework\Utility\ITimeFactory::class),
				$c->query(IDBConnection::class),
			);
		});
		$context->registerService(\OCA\ProjectCheck\Service\MobileCatalogService::class, function ($c) {
			return new \OCA\ProjectCheck\Service\MobileCatalogService(
				$c->query(\OCA\ProjectCheck\Service\ProjectService::class),
				$c->query(\OCA\ProjectCheck\Service\CustomerService::class),
				$c->query(\OCA\ProjectCheck\Service\FormSubmitIdempotencyService::class),
				$c->query(\OCP\L10N\IFactory::class)->get(self::APP_ID),
			);
		});
		$context->registerService(\OCA\ProjectCheck\Service\MobileSettlementService::class, function ($c) {
			return new \OCA\ProjectCheck\Service\MobileSettlementService(
				$c->query(\OCA\ProjectCheck\Service\ProjectService::class),
				$c->query(\OCA\ProjectCheck\Service\TimeEntryService::class),
				$c->query(\OCA\ProjectCheck\Service\TimeEntryBillingService::class),
				$c->query(\OCA\ProjectCheck\Service\ProjectSettlementService::class),
				$c->query(\OCP\L10N\IFactory::class)->get(self::APP_ID),
			);
		});
		$context->registerService(\OCA\ProjectCheck\Controller\MobileController::class, function ($c) {
			return new \OCA\ProjectCheck\Controller\MobileController(
				$c->query(\OCP\IRequest::class),
				$c->query(\OCP\IUserSession::class),
				$c->query(\OCA\ProjectCheck\Service\MobileGateService::class),
				$c->query(\OCA\ProjectCheck\Service\MobileBookingService::class),
				$c->query(\OCA\ProjectCheck\Service\MobileCatalogService::class),
				$c->query(\OCA\ProjectCheck\Service\MobileSettlementService::class),
				$c->query(IAppManager::class),
				$c->query(\OCP\IUserManager::class),
				$c->query(\OCP\Authentication\Token\IProvider::class),
				$c->query(\OCA\ProjectCheck\Agent\AgentContext::class),
				$c->query(\OCP\ICacheFactory::class),
			);
		});

		$context->registerService(\OCA\ProjectCheck\Listener\UserDeletedListener::class, function ($c) {
			return new \OCA\ProjectCheck\Listener\UserDeletedListener(
				$c->query(\OCA\ProjectCheck\Service\ProjectService::class),
				$c->query(\OCA\ProjectCheck\Db\UserAccountSnapshotMapper::class),
				$c->query(\OCA\ProjectCheck\Service\AccessControlService::class),
				$c->query(\OCA\ProjectCheck\Db\MobileSeatMapper::class),
				$c->query(\OCA\ProjectCheck\Db\MobileIdempotencyMapper::class),
				$c->query(\Psr\Log\LoggerInterface::class),
			);
		});

		$context->registerService(BackupBeforeUpdate::class, function ($c): BackupBeforeUpdate {
			return new BackupBeforeUpdate(
				$c->query(UpgradeBackupService::class),
			);
		});

		$context->registerService(EnsureProjectCheckSchema::class, function ($c): EnsureProjectCheckSchema {
			return new EnsureProjectCheckSchema(
				$c->query(IDBConnection::class),
				$c->query(IConfig::class),
			);
		});

		$context->registerService(EnsureAgentTables::class, function ($c): EnsureAgentTables {
			return new EnsureAgentTables(
				$c->query(IDBConnection::class),
			);
		});
		$context->registerService(UninstallAgentTables::class, function ($c): UninstallAgentTables {
			return new UninstallAgentTables(
				$c->query(IDBConnection::class),
			);
		});

		$context->registerService(\OCA\ProjectCheck\Command\SettlementRecomputeCommand::class, function ($c): \OCA\ProjectCheck\Command\SettlementRecomputeCommand {
			return new \OCA\ProjectCheck\Command\SettlementRecomputeCommand(
				$c->query(IDBConnection::class),
				$c->query(IConfig::class),
			);
		});

		$context->registerService(UninstallDropTables::class, function ($c): UninstallDropTables {
			return new UninstallDropTables(
				$c->query(\OCP\IDBConnection::class),
				$c->query(\OCP\IConfig::class),
				$c->query(IRootFolder::class),
			);
		});

		// ── Config & data transfer (test → production) ──────────────────
		$context->registerService(\OCA\ProjectCheck\ConfigTransfer\TransferManifest::class, fn () => new \OCA\ProjectCheck\ConfigTransfer\TransferManifest());
		$context->registerService(\OCA\ProjectCheck\ConfigTransfer\TransferHooks::class, function ($c): \OCA\ProjectCheck\ConfigTransfer\TransferHooks {
			return new \OCA\ProjectCheck\ConfigTransfer\TransferHooks(
				$c->query(\OCA\ProjectCheck\Service\AccessControlService::class),
				$c->query(UpgradeBackupService::class),
				$c->query(\Psr\Log\LoggerInterface::class),
			);
		});
		$context->registerService(\OCA\ProjectCheck\ConfigTransfer\TransferPendingStore::class, fn ($c) => new \OCA\ProjectCheck\ConfigTransfer\TransferPendingStore($c->query(IRootFolder::class), $c->query(\OCP\IConfig::class), self::APP_ID,
			$c->query(\Psr\Log\LoggerInterface::class),
		));
		$context->registerService(\OCA\ProjectCheck\ConfigTransfer\TransferReceiptStore::class, fn ($c) => new \OCA\ProjectCheck\ConfigTransfer\TransferReceiptStore($c->query(\OCP\IConfig::class), self::APP_ID));
		$context->registerService(\OCA\ProjectCheck\ConfigTransfer\TransferService::class, function ($c): \OCA\ProjectCheck\ConfigTransfer\TransferService {
			return new \OCA\ProjectCheck\ConfigTransfer\TransferService(
				$c->query(IDBConnection::class),
				$c->query(IConfig::class),
				$c->query(\OCP\IUserManager::class),
				$c->query(\OCP\IGroupManager::class),
				$c->query(IRootFolder::class),
				$c->query(IAppManager::class),
				$c->query(ILockingProvider::class),
				$c->query(\OCP\IURLGenerator::class),
				$c->query(\Psr\Log\LoggerInterface::class),
				$c->query(\OCA\ProjectCheck\ConfigTransfer\TransferManifest::class),
				$c->query(\OCA\ProjectCheck\ConfigTransfer\TransferHooks::class),
				$c->query(\OCA\ProjectCheck\ConfigTransfer\TransferPendingStore::class),
				$c->query(\OCA\ProjectCheck\ConfigTransfer\TransferReceiptStore::class),
				self::APP_ID,
				$c->query(\OCP\IAppConfig::class),
			);
		});
		$context->registerService(\OCA\ProjectCheck\BackgroundJob\TransferApplyJob::class, function ($c): \OCA\ProjectCheck\BackgroundJob\TransferApplyJob {
			return new \OCA\ProjectCheck\BackgroundJob\TransferApplyJob(
				$c->query(\OCP\AppFramework\Utility\ITimeFactory::class),
				$c->query(\OCA\ProjectCheck\ConfigTransfer\TransferService::class),
				$c->query(ILockingProvider::class),
				$c->query(\OCP\BackgroundJob\IJobList::class),
				$c->query(\Psr\Log\LoggerInterface::class),
			);
		});
		$context->registerService(\OCA\ProjectCheck\Controller\TransferApiController::class, function ($c): \OCA\ProjectCheck\Controller\TransferApiController {
			return new \OCA\ProjectCheck\Controller\TransferApiController(
				self::APP_ID,
				$c->query(\OCP\IRequest::class),
				$c->query(\OCA\ProjectCheck\ConfigTransfer\TransferHooks::class),
				$c->query(\OCA\ProjectCheck\ConfigTransfer\TransferService::class),
				$c->query(\OCP\BackgroundJob\IJobList::class),
				$c->query(\OCP\Security\Bruteforce\IThrottler::class),
				$c->query(\OCP\IGroupManager::class),
				$c->query(\OCP\IUserSession::class),
				$c->query(\OCP\L10N\IFactory::class),
			);
		});

		// Register event listeners
		$context->registerEventListener(UserDeletedEvent::class, \OCA\ProjectCheck\Listener\UserDeletedListener::class);
		$context->registerEventListener(UserDeletedEvent::class, \OCA\ProjectCheck\Listener\AgentUserDeletedListener::class);
		$context->registerEventListener(BeforeTemplateRenderedEvent::class, \OCA\ProjectCheck\Listener\EnrichTemplateNavigationContext::class);
		$context->registerEventListener(
			\OCP\Security\CSP\AddContentSecurityPolicyEvent::class,
			\OCA\ProjectCheck\Listener\CSPListener::class,
		);
	}

	/**
	 * Boot the app
	 */
	public function boot(IBootContext $context): void
	{
		$app = $context->getAppContainer();
		NavGate::register(
			$app,
			'projectcheck.page.index',
			'app.svg',
			'ProjectCheck',
			10,
			static fn(string $uid): bool => $app->get(\OCA\ProjectCheck\Service\AccessControlService::class)->canUseApp($uid),
		);

		// Load CSS and JS files ONLY on projectcheck routes to avoid leaking into other apps
		try {
			$request = $this->getContainer()->get(\OCP\IRequest::class);
			$path = $request->getPathInfo();
			if (strpos($path, '/apps/projectcheck') === 0 || strpos($path, '/index.php/apps/projectcheck') === 0) {
				Util::addStyle(self::APP_ID, 'projects');
				Util::addStyle(self::APP_ID, 'deletion-modal');
				Util::addScript(self::APP_ID, 'projects');
				Util::addScript(self::APP_ID, 'common/deletion-modal');
				Util::addScript(self::APP_ID, 'common/confirm-dialog');
				Util::addScript(self::APP_ID, 'service-worker-register');
			}
		} catch (\Throwable $e) {
			// If request is unavailable, do nothing to keep other apps safe
		}
	}

}
