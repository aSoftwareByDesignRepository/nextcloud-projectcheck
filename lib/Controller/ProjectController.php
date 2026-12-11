<?php

declare(strict_types=1);

/**
 * ProjectController for the projectcheck app
 *
 * @copyright Copyright (c) 2024, Nextcloud GmbH
 * @license AGPL-3.0-or-later
 */

namespace OCA\ProjectCheck\Controller;

use OCA\ProjectCheck\Service\ProjectService;
use OCA\ProjectCheck\Service\HourlyRateService;
use OCA\ProjectCheck\Service\CustomerService;
use OCA\ProjectCheck\Service\TimeEntryService;
use OCA\ProjectCheck\Exception\IdempotencyConflictException;
use OCA\ProjectCheck\Exception\RateResolutionException;
use OCA\ProjectCheck\Exception\ValidationException;
use OCA\ProjectCheck\Util\RateResolutionMessage;
use OCA\ProjectCheck\Util\CostRateMode;
use OCA\ProjectCheck\Util\ProjectCapacity;
use OCA\ProjectCheck\Util\ProjectFormPayload;
use OCA\ProjectCheck\Service\BudgetService;
use OCA\ProjectCheck\Service\DeletionService;
use OCA\ProjectCheck\Service\ActivityService;
use OCA\ProjectCheck\Service\FormSubmitIdempotencyService;
use OCA\ProjectCheck\Service\ProjectFileService;
use OCA\ProjectCheck\Service\ProjectMemberHourlyRateService;
use OCA\ProjectCheck\Service\ProjectSettlementService;
use OCA\ProjectCheck\Service\ListExportService;
use OCA\ProjectCheck\Db\ProjectSettlementFilter;
use OCA\ProjectCheck\Service\CSPService;
use OCA\ProjectCheck\Service\IRequestTokenProvider;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\DataResponse;
use OCP\AppFramework\Http\DataDownloadResponse;
use OCP\AppFramework\Http\Response;
use OCP\AppFramework\Http\TemplateResponse;
use OCP\AppFramework\Http\RedirectResponse;
use OCP\AppFramework\Http\JSONResponse;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\Attribute\UserRateLimit;
use OCP\AppFramework\Http\ContentSecurityPolicy;
use OCP\IRequest;
use OCP\IUserSession;
use OCP\IURLGenerator;
use OCP\IConfig;
use OCP\IL10N;
use OCA\ProjectCheck\Traits\StatsTrait;
use OCA\ProjectCheck\Db\ProjectMember;
use OCA\ProjectCheck\Db\UserAccountSnapshotMapper;
use OCP\IUserManager;

/**
 * Class ProjectController
 *
 * @package OCA\ProjectControl\Controller
 */
class ProjectController extends Controller
{
	use CSPTrait;
	use ErrorPageTrait;
	use StatsTrait;

	/** @var ProjectService */
	private $projectService;

	/** @var HourlyRateService */
	private $hourlyRateService;

	/** @var CustomerService */
	private $customerService;

	/** @var TimeEntryService */
	private $timeEntryService;

	/** @var BudgetService */
	private $budgetService;

	/** @var DeletionService */
	private $deletionService;

	/** @var ActivityService */
	private $activityService;

	/** @var ProjectFileService */
	private $projectFileService;

	/** @var IUserSession */
	private $userSession;

	/** @var IURLGenerator */
	private $urlGenerator;

	/** @var IConfig */
	private $config;

	/** @var IL10N */
	private $l;

	/** @var IRequestTokenProvider */
	private $requestTokenProvider;

	/** @var IUserManager */
	private $userManager;

	/** @var UserAccountSnapshotMapper */
	private $userAccountSnapshotMapper;

	/** @var ProjectMemberHourlyRateService */
	private $projectMemberHourlyRateService;

	/** @var ListExportService */
	private $listExportService;

	/** @var ProjectSettlementService */
	private $projectSettlementService;

	/** @var FormSubmitIdempotencyService */
	private $formSubmitIdempotency;

	/**
	 * ProjectController constructor
	 *
	 * @param string $appName
	 * @param IRequest $request
	 * @param ProjectService $projectService
	 * @param HourlyRateService $hourlyRateService
	 * @param CustomerService $customerService
	 * @param TimeEntryService $timeEntryService
	 * @param BudgetService $budgetService
	 * @param DeletionService $deletionService
	 * @param ActivityService $activityService
	 * @param ProjectFileService $projectFileService
	 * @param IUserSession $userSession
	 * @param IURLGenerator $urlGenerator
	 * @param IConfig $config
	 * @param CSPService $cspService
	 * @param IRequestTokenProvider $requestTokenProvider
	 * @param IL10N $l
	 * @param IUserManager $userManager
	 * @param UserAccountSnapshotMapper $userAccountSnapshotMapper
	 * @param ProjectMemberHourlyRateService $projectMemberHourlyRateService
	 * @param ListExportService $listExportService
	 * @param ProjectSettlementService $projectSettlementService
	 * @param FormSubmitIdempotencyService $formSubmitIdempotency
	 */
	public function __construct(
		string $appName,
		IRequest $request,
		ProjectService $projectService,
		HourlyRateService $hourlyRateService,
		CustomerService $customerService,
		TimeEntryService $timeEntryService,
		BudgetService $budgetService,
		DeletionService $deletionService,
		ActivityService $activityService,
		ProjectFileService $projectFileService,
		IUserSession $userSession,
		IURLGenerator $urlGenerator,
		IConfig $config,
		CSPService $cspService,
		IRequestTokenProvider $requestTokenProvider,
		IL10N $l,
		IUserManager $userManager,
		UserAccountSnapshotMapper $userAccountSnapshotMapper,
		ProjectMemberHourlyRateService $projectMemberHourlyRateService,
		ListExportService $listExportService,
		ProjectSettlementService $projectSettlementService,
		FormSubmitIdempotencyService $formSubmitIdempotency
	) {
		parent::__construct($appName, $request);
		$this->projectService = $projectService;
		$this->hourlyRateService = $hourlyRateService;
		$this->customerService = $customerService;
		$this->timeEntryService = $timeEntryService;
		$this->budgetService = $budgetService;
		$this->deletionService = $deletionService;
		$this->activityService = $activityService;
		$this->projectFileService = $projectFileService;
		$this->userSession = $userSession;
		$this->urlGenerator = $urlGenerator;
		$this->config = $config;
		$this->requestTokenProvider = $requestTokenProvider;
		$this->l = $l;
		$this->userManager = $userManager;
		$this->userAccountSnapshotMapper = $userAccountSnapshotMapper;
		$this->projectMemberHourlyRateService = $projectMemberHourlyRateService;
		$this->listExportService = $listExportService;
		$this->projectSettlementService = $projectSettlementService;
		$this->formSubmitIdempotency = $formSubmitIdempotency;
		$this->setCspService($cspService);
	}

	/**
	 * Roster rows for project-detail: active first; former with read-only display.
	 *
	 * @return array{0: list<array<string, mixed>>, 1: list<array<string, mixed>>}
	 */
	private function buildProjectTeamRosterForTemplate(int $projectId, \OCA\ProjectCheck\Db\Project $project): array
	{
		$g = $this->projectService->getProjectTeamGrouped($projectId);
		$mode = $project->getCostRateMode();
		return [
			$this->mapProjectMembersToRoster($projectId, $g['active'], false, $mode),
			$this->mapProjectMembersToRoster($projectId, $g['former'], true, $mode),
		];
	}

	/**
	 * @param list<ProjectMember> $members
	 * @return list<array<string, mixed>>
	 */
	private function mapProjectMembersToRoster(int $projectId, array $members, bool $isFormer, string $costRateMode): array
	{
		$roster = [];
		$today = gmdate('Y-m-d');
		foreach ($members as $m) {
			$uid = $m->getUserId();
			$live = $this->userManager->get($uid);
			$display = $live && $live->getDisplayName() !== '' ? $live->getDisplayName() : null;
			if ($display === null) {
				$s = $this->userAccountSnapshotMapper->findByUserId($uid);
				$display = $s !== null ? $s->getDisplayName() : $uid;
			}
			$hours = $this->timeEntryService->getTotalHoursForProjectAndUser($projectId, $uid);
			$row = [
				'id' => $m->getId(),
				'user_id' => $uid,
				'name' => $display,
				'role' => $m->getRole(),
				'hours' => round($hours, 2),
				'is_former' => $isFormer,
				'profile_url' => $live ? $this->urlGenerator->linkToRoute('projectcheck.employee.show', ['userId' => $uid]) : null,
			];
			if (!$isFormer && $costRateMode === CostRateMode::PROJECT_MEMBER) {
				try {
					$row['current_rate'] = $this->projectMemberHourlyRateService->resolveRateForProjectMember($projectId, $uid, $today);
				} catch (\Throwable $e) {
					$row['current_rate'] = null;
				}
				$history = [];
				foreach ($this->projectMemberHourlyRateService->listRatesForMember($projectId, $uid) as $rateRow) {
					$ef = $rateRow->getEffectiveFrom();
					$history[] = [
						'rate' => $rateRow->getHourlyRate(),
						'effective_from' => $ef ? $ef->format('Y-m-d') : '',
					];
				}
				usort($history, static fn (array $a, array $b): int => strcmp($b['effective_from'], $a['effective_from']));
				$row['rate_history'] = array_slice($history, 0, 5);
				$row['update_rate_url'] = $this->urlGenerator->linkToRoute('projectcheck.project.updateTeamMember', [
					'id' => $projectId,
					'userId' => $uid,
				]);
			}
			$roster[] = $row;
		}
		return $roster;
	}

	/**
	 * Display project list
	 *
	 * @return TemplateResponse
	 */
	#[NoAdminRequired]
	#[NoCSRFRequired]
	public function index(): TemplateResponse
	{
		$user = $this->userSession->getUser();
		if (!$user) {
			$response = new TemplateResponse($this->appName, 'error', $this->errorPageGuest($this->l->t('User not authenticated')), 'guest');
			return $this->configureCSP($response, 'guest');
		}

		// Get user's default items per page setting
		$userId = $user->getUID();
		$appItemsPerPage = $this->config->getAppValue($this->appName, 'items_per_page', '20');
		$defaultItemsPerPage = $this->config->getUserValue($userId, $this->appName, 'items_per_page', $appItemsPerPage);

		$statusParam = $this->request->getParam('status', null);
		$page = max(1, (int)$this->request->getParam('page', 1));

		// Allowlisted sort columns (user-facing -> DB or computed)
		$allowedSortColumns = ['name', 'customer', 'type', 'status', 'remaining_budget', 'progress'];
		$requestedSort = $this->request->getParam('sort', 'remaining_budget');
		$sort = in_array($requestedSort, $allowedSortColumns, true) ? $requestedSort : 'remaining_budget';
		$requestedDirection = strtolower((string)$this->request->getParam('direction', 'asc'));
		$direction = ($requestedDirection === 'desc') ? 'desc' : 'asc';

		// Map user-facing sort to DB column for ProjectService
		$sortToDbColumn = [
			'name' => 'name',
			'customer' => 'customer_name',
			'type' => 'project_type',
			'status' => 'status',
		];
		$dbSortable = isset($sortToDbColumn[$sort]);
		$dbSort = $dbSortable ? $sortToDbColumn[$sort] : 'created_at';
		$dbDirection = ($direction === 'asc') ? 'ASC' : 'DESC';

		$filters = [
			'search' => $this->request->getParam('search', ''),
			'status' => $statusParam === null ? 'Active' : $statusParam,
			'priority' => $this->request->getParam('priority', ''),
			'project_type' => $this->request->getParam('project_type', ''),
			'customer_id' => $this->request->getParam('customer_id', ''),
			'settlement' => ProjectSettlementFilter::normalize((string)$this->request->getParam('settlement', '')),
			'limit' => $defaultItemsPerPage ? intval($defaultItemsPerPage) : 20,
			'offset' => ($page - 1) * ($defaultItemsPerPage ? intval($defaultItemsPerPage) : 20),
			'sort' => $dbSort,
			'direction' => $dbDirection,
		];

		$enrichedProjects = $this->projectService->getProjectsForListView($filters, $sort, $direction, $userId);

		$totalProjects = $this->projectService->countProjectsForUser($filters, $userId);
		$totalPages = (int)max(1, ceil($totalProjects / $filters['limit']));
		if ($page > $totalPages) {
			$page = $totalPages;
			$filters['offset'] = ($page - 1) * $filters['limit'];
			$enrichedProjects = $this->projectService->getProjectsForListView($filters, $sort, $direction, $userId);
		}

		// Get common stats for the sidebar
		$stats = $this->getCommonStats($this->projectService, $this->customerService, $this->timeEntryService, $userId);

		// Get customers for the filter dropdown
		$customers = $this->customerService->getCustomersForSelectForUser($userId);

		// Settlement chip + outstanding line per row (spec §12.5). Uses only
		// the stl_* counters already loaded on the entities — no extra queries.
		$settlementInfoByProject = $this->projectSettlementService->enrichProjectsWithSettlementInfo(
			array_map(static fn (array $item) => $item['project'], $enrichedProjects),
			$userId
		);

		$response = new TemplateResponse($this->appName, 'projects', [
			'projects' => $enrichedProjects,
			'settlementInfoByProject' => $settlementInfoByProject,
			'filters' => array_merge($filters, ['sort' => $sort, 'direction' => $direction]),
			'stats' => $stats,
			'customers' => $customers,
			'sort' => $sort,
			'direction' => $direction,
			'pagination' => [
				'page' => $page,
				'perPage' => $filters['limit'],
				'totalEntries' => $totalProjects,
				'totalPages' => $totalPages,
			],
			'createUrl' => $this->urlGenerator->linkToRoute('projectcheck.project.create'),
			'projectsUrl' => $this->urlGenerator->linkToRoute('projectcheck.project.index'),
			// Placeholder URLs for str_replace('PROJECT_ID', $id, …): the {id}
			// route params are pinned \d+ (strict-id class), so a literal
			// 'PROJECT_ID' can no longer be passed to linkToRoute — append the
			// placeholder to the collection URL instead (same final shape).
			'showUrl' => $this->urlGenerator->linkToRoute('projectcheck.project.index') . '/PROJECT_ID',
			'editUrl' => $this->urlGenerator->linkToRoute('projectcheck.project.index') . '/PROJECT_ID/edit',
			'customersUrl' => $this->urlGenerator->linkToRoute('projectcheck.customer.index'),
			'timeEntriesUrl' => $this->urlGenerator->linkToRoute('projectcheck.time_entry.index'),
			'dashboardUrl' => $this->urlGenerator->linkToRoute('projectcheck.dashboard.index'),
			'canCreateProject' => $this->projectService->canUserCreateProject($userId),
			'urlGenerator' => $this->urlGenerator,
			'exportUrl' => $this->urlGenerator->linkToRoute('projectcheck.project.export'),
		]);

		return $this->configureCSP($response);
	}

	/**
	 * Export the project list as CSV or JSON.
	 *
	 * Accepts the same filters as {@see index()} (search, status, priority,
	 * project_type, customer_id, sort, direction) but never paginates: the
	 * export always covers every project the user may see that matches the
	 * active filters, so the file agrees with the on-screen list across all
	 * pages. Format is chosen via `?format=csv|json` (default csv).
	 *
	 * Rate-limited because the export materialises the user's whole
	 * accessible project set (including per-project budget aggregation)
	 * into a single response: it is the most expensive read endpoint on
	 * this controller and the most attractive one for data scraping.
	 *
	 * @return Response DataDownloadResponse on success; DataResponse on auth/validation errors
	 */
	#[NoAdminRequired]
	#[NoCSRFRequired]
	#[UserRateLimit(limit: 10, period: 60)]
	public function export(): Response
	{
		$user = $this->userSession->getUser();
		if (!$user) {
			return new DataResponse(['error' => $this->l->t('User not authenticated')], 401);
		}

		try {
			$userId = $user->getUID();
			$format = $this->listExportService->normalizeFormat(
				(string)$this->request->getParam('format', ListExportService::FORMAT_CSV)
			);

			// Same allowlist as index(); anything unknown falls back to the default.
			$allowedSortColumns = ['name', 'customer', 'type', 'status', 'remaining_budget', 'progress'];
			$requestedSort = (string)$this->request->getParam('sort', 'remaining_budget');
			$sort = in_array($requestedSort, $allowedSortColumns, true) ? $requestedSort : 'remaining_budget';
			$direction = strtolower((string)$this->request->getParam('direction', 'asc')) === 'desc' ? 'desc' : 'asc';

			// Same filter semantics as index(): a missing status means "Active",
			// an explicit "all" disables the status filter (handled by the service).
			$statusParam = $this->request->getParam('status', null);
			$filters = [
				'search' => (string)$this->request->getParam('search', ''),
				'status' => $statusParam === null ? 'Active' : (string)$statusParam,
				'priority' => (string)$this->request->getParam('priority', ''),
				'project_type' => (string)$this->request->getParam('project_type', ''),
				'customer_id' => (string)$this->request->getParam('customer_id', ''),
				'settlement' => ProjectSettlementFilter::normalize((string)$this->request->getParam('settlement', '')),
			];

			// Per-user visibility scoping happens inside getProjectsForListView
			// (accessible-project id list), exactly as on the list page.
			$enrichedProjects = $this->projectService->getProjectsForListView($filters, $sort, $direction, $userId);
			if ($this->listExportService->exceedsMaxRows(count($enrichedProjects))) {
				return new DataResponse([
					'error' => $this->l->t(
						'Too many rows to export (limit %s). Narrow your filters and try again.',
						[number_format(ListExportService::MAX_EXPORT_ROWS)]
					),
				], 422);
			}

			$settlementInfoByProject = $this->projectSettlementService->enrichProjectsWithSettlementInfo(
				array_map(static fn (array $item) => $item['project'], $enrichedProjects),
				$userId
			);

			$packed = $this->listExportService->exportProjects($enrichedProjects, $format, $settlementInfoByProject);
			return $this->listExportService->toDownloadResponse($packed);
		} catch (\Throwable $e) {
			return new DataResponse(['error' => $this->l->t('Export failed. Please try again.')], 500);
		}
	}

	/**
	 * Display project creation form
	 *
	 * @return TemplateResponse
	 */
	#[NoAdminRequired]
	#[NoCSRFRequired]
	public function create(): TemplateResponse
	{
		$user = $this->userSession->getUser();
		if (!$user) {
			$response = new TemplateResponse($this->appName, 'error', $this->errorPageGuest($this->l->t('User not authenticated')), 'guest');
			return $this->configureCSP($response, 'guest');
		}

		$userId = $user->getUID();
		if (!$this->projectService->canUserCreateProject($userId)) {
			$response = new TemplateResponse($this->appName, 'error', $this->errorPage($this->l->t('Access denied')), 'main');
			return $this->configureCSP($response, 'main');
		}

		// Get pre-selected customer ID from URL parameter
		$selectedCustomerId = $this->request->getParam('customer_id', null);

		$response = new TemplateResponse(
			$this->appName,
			'project-form',
			$this->buildProjectCreateFormContext(
				$userId,
				is_scalar($selectedCustomerId) ? (string) $selectedCustomerId : null
			)
		);

		return $this->configureCSP($response);
	}

	/**
	 * Full template context for the project-form in create mode.
	 *
	 * Shared by {@see create()} and the store() failure re-render so the
	 * re-rendered form is byte-for-byte the same surface (customer select,
	 * defaults, stats, urls, fresh idempotency nonce) plus the draft and
	 * field-error overlays added by the caller.
	 *
	 * @return array<string, mixed>
	 */
	private function buildProjectCreateFormContext(string $userId, ?string $selectedCustomerId): array
	{
		// Get user's default settings for pre-filling the form
		$defaultSettings = [
			'hourly_rate' => $this->config->getUserValue(
				$userId,
				$this->appName,
				'default_hourly_rate',
				$this->config->getAppValue($this->appName, 'default_hourly_rate', '50.00')
			),
			'status' => $this->config->getUserValue(
				$userId,
				$this->appName,
				'default_project_status',
				$this->config->getAppValue($this->appName, 'default_project_status', 'Active')
			),
			'priority' => $this->config->getUserValue(
				$userId,
				$this->appName,
				'default_project_priority',
				$this->config->getAppValue($this->appName, 'default_project_priority', 'Medium')
			)
		];

		// Get customers for the dropdown
		$customers = $this->customerService->getCustomersForSelectForUser($userId);

		// Get common stats for the sidebar
		$stats = $this->getCommonStats($this->projectService, $this->customerService, null, $userId);

		$currency = strtoupper(trim((string) $this->config->getAppValue($this->appName, 'currency', 'EUR')));
		if (preg_match('/^[A-Z]{3}$/', $currency) !== 1) {
			$currency = 'EUR';
		}

		return [
			'project' => null,
			'mode' => 'create',
			'customers' => $customers,
			'selectedCustomerId' => $selectedCustomerId,
			'defaultSettings' => $defaultSettings,
			'stats' => $stats,
			'indexUrl' => $this->urlGenerator->linkToRoute('projectcheck.project.index'),
			'formAction' => $this->urlGenerator->linkToRoute('projectcheck.project.store'),
			'urlGenerator' => $this->urlGenerator,
			'orgCurrency' => $currency,
			'costRateModeLocked' => false,
			'employeesIndexUrl' => $this->urlGenerator->linkToRoute('projectcheck.employee.index'),
			'canCreateCustomer' => $this->projectService->canUserCreateCustomer($userId),
			'customerStoreUrl' => $this->urlGenerator->linkToRoute('projectcheck.customer.store'),
			'customerCreateUrl' => $this->urlGenerator->linkToRoute('projectcheck.customer.create'),
			// Always a fresh nonce — the submitted one may be claimed/burned.
			'createIdempotencyNonce' => $this->formSubmitIdempotency->mintNonce(),
		];
	}

	/**
	 * Re-render the create form after a failed non-XHR store().
	 *
	 * A RedirectResponse to the index would throw away everything the user
	 * typed (pc-store-redirect-draft-loss) and could only communicate via a
	 * single banner. Instead the form is rendered again with the submitted
	 * draft repopulated and — for {@see ValidationException} — the
	 * getErrors() map rendered inline per field (aria-invalid + linked
	 * .form-error, WCAG 3.3.1/3.3.3). File inputs (project_files) cannot be
	 * repopulated; browsers intentionally forbid presetting them.
	 *
	 * @param array<string, mixed> $data Raw submitted params (draft source)
	 * @param array<string|int, string> $fieldErrors field-name => localized message
	 */
	private function renderProjectCreateForm(array $data, array $fieldErrors, string $formErrorText, string $userId): TemplateResponse
	{
		$draft = $this->projectFormDraft($data);
		$context = $this->buildProjectCreateFormContext(
			$userId,
			isset($draft['customer_id']) && $draft['customer_id'] !== '' ? $draft['customer_id'] : null
		);
		$context['draft'] = $draft;
		$context['fieldErrors'] = $fieldErrors;
		$context['formErrorText'] = $formErrorText;

		$response = new TemplateResponse($this->appName, 'project-form', $context);
		$response->setStatus(Http::STATUS_UNPROCESSABLE_ENTITY);
		return $this->configureCSP($response);
	}

	/**
	 * Submitted create-form values to repopulate after a failed POST.
	 * Allowlisted to the writable form fields, cast to strings (the template
	 * escapes via p()); non-scalar params are dropped. start_date/end_date
	 * are normalized to Y-m-d when the accepted European format was used so
	 * type="date" inputs can display them again.
	 *
	 * @param array<string, mixed> $data
	 * @return array<string, string>
	 */
	private function projectFormDraft(array $data): array
	{
		$draft = [];
		foreach (ProjectFormPayload::ALLOWED_FIELDS as $field) {
			if (!array_key_exists($field, $data)) {
				continue;
			}
			$value = $data[$field];
			if ($value === null || (!is_scalar($value) && !(is_object($value) && method_exists($value, '__toString')))) {
				continue;
			}
			$value = (string) $value;
			if (($field === 'start_date' || $field === 'end_date') && $value !== '') {
				$value = $this->normalizeDraftDate($value);
			}
			$draft[$field] = $value;
		}
		return $draft;
	}

	/**
	 * Convert the European date format (dd.mm.yyyy) accepted by
	 * ProjectService::parseEuropeanDate to ISO Y-m-d for the date input.
	 * ISO and unparseable values pass through unchanged — the browser then
	 * renders an empty date input rather than a silently clamped date.
	 */
	private function normalizeDraftDate(string $value): string
	{
		if (preg_match('/^(\d{2})\.(\d{2})\.(\d{4})$/', $value, $m) === 1
			&& checkdate((int) $m[2], (int) $m[1], (int) $m[3])) {
			return $m[3] . '-' . $m[2] . '-' . $m[1];
		}
		return $value;
	}

	/**
	 * Defensive copy of ValidationException::getErrors(): keep only
	 * non-empty string messages, clipped to the same length cap as other
	 * user-facing error text. Positional (int-keyed) messages are kept so
	 * they still surface in the form-level alert — they just cannot be
	 * pinned to a named control.
	 *
	 * @param array<mixed> $errors
	 * @return array<string|int, string>
	 */
	private function sanitizeFieldErrors(array $errors): array
	{
		$out = [];
		foreach ($errors as $field => $message) {
			if ((!is_string($field) && !is_int($field)) || $field === '' || !is_string($message) || trim($message) === '') {
				continue;
			}
			$out[$field] = $this->clipUserFacingError($message);
		}
		return $out;
	}

	/**
	 * Map a known store() failure message to the form field it belongs to so
	 * the non-XHR re-render can pin the message inline even for the plain
	 * \Exception validation failures the service throws today. Same
	 * allowlist philosophy as {@see toSafeProjectErrorMessage()} — unknown
	 * messages map to no field and surface only in the form-level alert.
	 */
	private function projectFieldKeyForError(\Exception $e): ?string
	{
		$message = trim($e->getMessage());
		$mapped = match ($message) {
			'Customer is required', 'Customer not found' => 'customer_id',
			'Project name must be 100 characters or less' => 'name',
			'Short description must be 500 characters or less' => 'short_description',
			'Detailed description must be 2000 characters or less' => 'detailed_description',
			'Hourly rate must be a non-negative number',
			'Hourly rate is required when the project has a budget in project-rate mode' => 'hourly_rate',
			'Total budget must be a non-negative number',
			'Budget too low for the specified hourly rate' => 'total_budget',
			'Available hours must be a non-negative number' => 'available_hours',
			'Invalid start or end date' => 'start_date',
			'End date must be on or after the start date' => 'end_date',
			'Invalid status value',
			'New projects cannot be created as archived. Create an active project and use “Archive” from the project view.' => 'status',
			'Invalid priority value' => 'priority',
			'Invalid project type value' => 'project_type',
			default => null,
		};
		if ($mapped !== null) {
			return $mapped;
		}
		if (preg_match("/^Field '([a-z_]+)' is required$/", $message, $m) === 1
			&& in_array($m[1], ['name', 'short_description', 'customer_id'], true)) {
			return $m[1];
		}
		return null;
	}

	/**
	 * Store new project
	 *
	 * Non-XHR failure handling (pc-store-redirect-draft-loss):
	 * - ValidationException → re-render project-form in create mode with the
	 *   submitted draft and the getErrors() map pinned inline per field.
	 * - other \Exception → same re-render with the safe message as the
	 *   form-level alert (and an inline field error when the message is a
	 *   known, mappable validation failure) — never a bare banner redirect
	 *   that loses the draft.
	 * - IdempotencyConflictException stays a redirect: replaying the same
	 *   nonce with a different payload means another submission may already
	 *   have committed; a fresh form would invite a duplicate project.
	 *
	 * @return RedirectResponse|DataResponse|TemplateResponse
	 */
	#[NoAdminRequired]
	#[UserRateLimit(limit: 30, period: 60)]
	public function store(): RedirectResponse|DataResponse|TemplateResponse
	{
		$user = $this->userSession->getUser();
		if (!$user) {
			if ($this->request->getHeader('X-Requested-With') === 'XMLHttpRequest') {
				return new DataResponse($this->errorPayload($this->l->t('User not authenticated')), 401);
			}
			return new RedirectResponse($this->urlGenerator->linkToRoute('projectcheck.project.index'));
		}

		$userId = $user->getUID();
		if (!$this->projectService->canUserCreateProject($userId)) {
			if ($this->request->getHeader('X-Requested-With') === 'XMLHttpRequest') {
				return new DataResponse($this->errorPayload($this->l->t('Access denied')), 403);
			}
			return new RedirectResponse($this->urlGenerator->linkToRoute('projectcheck.project.index', ['message' => 'error', 'error_text' => $this->l->t('Access denied')]));
		}

		$data = $this->request->getParams();
		try {
			$nonce = isset($data['pc_form_nonce']) && is_string($data['pc_form_nonce'])
				? $data['pc_form_nonce']
				: null;
			$projectId = $this->formSubmitIdempotency->rememberCreate($userId, $nonce, function () use ($data, $userId): int {
				$created = $this->projectService->createProject($data);
				try {
					$this->activityService->logProjectCreated($userId, $created);
				} catch (\Throwable) {
					// best-effort
				}
				return (int) $created->getId();
			}, $this->createPayloadFingerprint($data));
			$project = $this->projectService->getProject($projectId);
			if ($project === null) {
				throw new \RuntimeException('Project not found after create');
			}

			$fileWarning = null;
			$uploads = $this->request->getUploadedFile('project_files');
			if ($uploads) {
				try {
					$this->projectFileService->addFilesFromUpload($project->getId(), $uploads, $user->getUID());
				} catch (\Throwable $fileError) {
					// Project row is already committed — do not report total create failure
					// (that orphans a usable project and invites duplicate retries).
					$fileWarning = $this->l->t('Project was created, but one or more files could not be uploaded. You can add files from the project page.');
				}
			}

			// Return appropriate response based on request type
			if ($this->request->getHeader('X-Requested-With') === 'XMLHttpRequest') {
				$payload = ['success' => true, 'message' => $this->l->t('Project created successfully'), 'project' => $project->getId()];
				if ($fileWarning !== null) {
					$payload['warning'] = $fileWarning;
				}
				return new DataResponse($payload);
			}

			$urlParams = [
				'id' => $project->getId(),
				'message' => $fileWarning !== null ? 'created_files_partial' : 'created',
			];
			if ($fileWarning !== null) {
				$urlParams['error_text'] = $fileWarning;
			}
			$url = $this->urlGenerator->linkToRoute('projectcheck.project.show', $urlParams);
			return new RedirectResponse($url);
		} catch (IdempotencyConflictException $e) {
			// Same nonce, different payload → 409, never a silent replay.
			$safeError = $this->l->t('This form was already submitted with different data. Reload the page and try again.');
			if ($this->request->getHeader('X-Requested-With') === 'XMLHttpRequest') {
				return new DataResponse($this->errorPayload($safeError), 409);
			}
			$url = $this->urlGenerator->linkToRoute('projectcheck.project.index', ['message' => 'error', 'error_text' => $safeError]);
			return new RedirectResponse($url);
		} catch (ValidationException $e) {
			$safeError = $this->toSafeProjectErrorMessage($e, $this->l->t('Could not create project. Please check your input.'));
			if ($this->request->getHeader('X-Requested-With') === 'XMLHttpRequest') {
				return new DataResponse($this->errorPayload($safeError), 400);
			}
			// Re-render the create form: draft repopulated, field errors inline.
			return $this->renderProjectCreateForm($data, $this->sanitizeFieldErrors($e->getErrors()), $safeError, $userId);
		} catch (\Exception $e) {
			$safeError = $this->toSafeProjectErrorMessage($e, $this->l->t('Could not create project. Please check your input.'));
			// Return appropriate response based on request type
			if ($this->request->getHeader('X-Requested-With') === 'XMLHttpRequest') {
				return new DataResponse($this->errorPayload($safeError), 400);
			}

			// Re-render the create form with the draft + alert instead of a
			// bare index redirect that loses everything the user typed. When
			// the failure is a known validation message, pin it to its field.
			$fieldKey = $this->projectFieldKeyForError($e);
			$fieldErrors = $fieldKey !== null ? [$fieldKey => $safeError] : [];
			return $this->renderProjectCreateForm($data, $fieldErrors, $safeError, $userId);
		}
	}

	/**
	 * Display project details
	 *
	 * @param int $id
	 * @return TemplateResponse
	 */
	#[NoAdminRequired]
	#[NoCSRFRequired]
	public function show(int $id): TemplateResponse
	{
		$user = $this->userSession->getUser();
		if (!$user) {
			$response = new TemplateResponse($this->appName, 'error', $this->errorPageGuest($this->l->t('User not authenticated')), 'guest');
			return $this->configureCSP($response, 'guest');
		}

		// Capability before existence: missing and foreign project ids must be
		// indistinguishable (existence-oracle hardening).
		if (!$this->projectService->canUserAccessProject($user->getUID(), $id)) {
			$response = new TemplateResponse($this->appName, 'error', $this->errorPageGuest($this->l->t('Access denied')), 'guest');
			return $this->configureCSP($response, 'guest');
		}
		$project = $this->projectService->getProject($id);
		if (!$project) {
			$response = new TemplateResponse($this->appName, 'error', $this->errorPageProjects($this->l->t('Project not found')), 'guest');
			return $this->configureCSP($response, 'guest');
		}

		// Get additional project data (roster: active = current team; former = account removed, read-only)
		[ $teamMembersActive, $teamMembersFormer ] = $this->buildProjectTeamRosterForTemplate($id, $project);
		$teamMembers = array_merge($teamMembersActive, $teamMembersFormer);

		// Get real time entry data
		$timeEntries = $this->timeEntryService->getTimeEntriesByProject($id);
		$totalHours = $this->timeEntryService->getTotalHoursForProject($id);
		$budgetConsumption = $this->timeEntryService->getTotalCostForProject($id);
		$timeEntriesCount = count($timeEntries);

		// Get comprehensive budget information
		$budgetInfo = $this->budgetService->getProjectBudgetInfo($project, $user->getUID());

		// Get yearly statistics for the project
		$yearlyStats = $this->timeEntryService->getYearlyStatsForProject($id);

		// Get recent time entries (last 5) with display names for the shared table chrome
		$recentTimeEntries = array_slice($timeEntries, 0, 5);
		$timeEntryUserNames = [];
		foreach ($recentTimeEntries as $recentEntry) {
			if (!($recentEntry instanceof \OCA\ProjectCheck\Db\TimeEntry)) {
				continue;
			}
			$uid = (string)$recentEntry->getUserId();
			if ($uid === '' || isset($timeEntryUserNames[$uid])) {
				continue;
			}
			$ncUser = $this->userManager->get($uid);
			$display = $ncUser !== null ? trim((string)$ncUser->getDisplayName()) : '';
			$timeEntryUserNames[$uid] = $display !== '' ? $display : $uid;
		}

		// Get customer name from the project data
		$customerName = $project->getCustomerName() ?: 'Customer #' . $project->getCustomerId();
		$createdBy = $project->getCreatedBy();
		$teamMembersCount = count($teamMembers) > 0 ? count($teamMembers) : 1;

		// Calculate project progress from authoritative budget info
		$projectProgress = ProjectCapacity::progressPercent($budgetInfo, (float) $totalHours);

		$warningLevel = (string) ($budgetInfo['warning_level'] ?? 'none');

		$projectFiles = $this->projectFileService->listFiles($id, $user->getUID());
		$uid = $user->getUID();
		$canEdit = $this->projectService->canUserEditProject($uid, $id);
		$canChangeStatus = $this->projectService->canUserChangeProjectStatus($uid, $id);
		$canManageFiles = $canEdit;
		$canManageMembers = $this->projectService->canUserManageMembers($uid, $id) && $project->isEditableState();
		// canAddTimeEntry honours the per-mode admin override (admins may log time
		// on projects with a fixed project rate or employee master rate even when
		// they are not on the team).
		$canAddTimeEntry = $this->projectService->canUserAddTimeEntryForProject($uid, $id);
		$usingAdminTimeEntryOverride = $canAddTimeEntry
			&& $this->projectService->isUsingAdminTimeEntryOverride($uid, $id);
		$canViewMemberTimeEntries = $this->projectService->canUserAccessProject($uid, $id);
		$canViewMemberProfiles = $this->projectService->canUserAccessProject($uid, $id);

		$allowedStatusTargets = $this->projectService->getAllowedStatusTargets($project->getStatus());
		// Expose to JS as JSON
		$statusTargetsJson = json_encode($allowedStatusTargets) ?: '[]';

		// Get common stats for the sidebar
		$stats = $this->getCommonStats($this->projectService, $this->customerService, $this->timeEntryService, $uid);

		$requestToken = $this->requestTokenProvider->getEncryptedRequestToken();
		$pricingModeLabel = $this->pricingModeLabel($project->getCostRateMode());
		$showCreatedBanner = (string) $this->request->getParam('message', '') === 'created';
		$showCreatedFilesPartialBanner = (string) $this->request->getParam('message', '') === 'created_files_partial';
		$createdFilesPartialText = '';
		if ($showCreatedFilesPartialBanner) {
			$raw = $this->request->getParam('error_text', '');
			$createdFilesPartialText = is_string($raw) ? trim($raw) : '';
			if (function_exists('mb_substr') && mb_strlen($createdFilesPartialText) > 280) {
				$createdFilesPartialText = mb_substr($createdFilesPartialText, 0, 279) . '…';
			} elseif (strlen($createdFilesPartialText) > 280) {
				$createdFilesPartialText = substr($createdFilesPartialText, 0, 279) . '…';
			}
		}

		// Settlement read model + full-settle endpoints (feature spec §12.3/§12.4).
		$settlementInfo = $this->projectSettlementService->getSettlementInfo($project, $uid);
		$settlementReviewUrl = $this->urlGenerator->linkToRoute('projectcheck.time_entry.index', [
			'project_id' => $id,
			'billing_status' => 'open',
		]);
		$invoicingCheckCreateUrl = null;
		$invoicingCheckReceivablesUrl = null;
		$invoicingCheckUnpaid = null;
		try {
			$appManager = \OCP\Server::get(\OCP\App\IAppManager::class);
			if ($appManager->isEnabledForUser('invoicecheck')) {
				$invoicingCheckCreateUrl = $this->urlGenerator->linkToRoute('invoicecheck.page.createForm', [
					'customerId' => (int) $project->getCustomerId(),
					'projectId' => $id,
				]);
				$invoicingCheckReceivablesUrl = $this->urlGenerator->linkToRoute('invoicecheck.page.receivables', [
					'projectId' => $id,
				]);
				// Soft feature-detect: older IC without summarizeUnpaidByPcProject → strip hidden.
				if (class_exists(\OCA\InvoiceCheck\Facade\CrmInvoiceReadFacade::class)) {
					$facade = \OCP\Server::get(\OCA\InvoiceCheck\Facade\CrmInvoiceReadFacade::class);
					if (is_object($facade) && method_exists($facade, 'summarizeUnpaidByPcProject')) {
						$rollup = $facade->summarizeUnpaidByPcProject($id);
						if (is_array($rollup)
							&& array_key_exists('remainingCents', $rollup)
							&& array_key_exists('unpaidInvoiceCount', $rollup)
						) {
							$invoicingCheckUnpaid = [
								'remainingCents' => (int) $rollup['remainingCents'],
								'unpaidInvoiceCount' => (int) $rollup['unpaidInvoiceCount'],
								'overdueCount' => (int) ($rollup['overdueCount'] ?? 0),
							];
						}
					}
				}
			}
		} catch (\Throwable) {
			$invoicingCheckCreateUrl = null;
			$invoicingCheckReceivablesUrl = null;
			$invoicingCheckUnpaid = null;
		}
		$response = new TemplateResponse($this->appName, 'project-detail', [
			'project' => $project,
			'pricingModeLabel' => $pricingModeLabel,
			'costRateMode' => $project->getCostRateMode(),
			'hideAddAllTeam' => $project->getCostRateMode() === CostRateMode::PROJECT_MEMBER,
			'showCreatedBanner' => $showCreatedBanner,
			'showCreatedFilesPartialBanner' => $showCreatedFilesPartialBanner,
			'createdFilesPartialText' => $createdFilesPartialText,
			'teamMembers' => $teamMembers,
			'teamMembersActive' => $teamMembersActive,
			'teamMembersFormer' => $teamMembersFormer,
			'timeEntries' => $recentTimeEntries,
			'timeEntryUserNames' => $timeEntryUserNames,
			'customerName' => $customerName,
			'createdBy' => $createdBy,
			'totalHours' => $totalHours,
			'budgetConsumption' => $budgetConsumption,
			'timeEntriesCount' => $timeEntriesCount,
			'teamMembersCount' => $teamMembersCount,
			'projectProgress' => round($projectProgress, 1),
			'warningLevel' => $warningLevel,
			'budgetInfo' => $budgetInfo,
			'yearlyStats' => $yearlyStats,
			'stats' => $stats,
			'projectFiles' => $projectFiles,
			'canManageFiles' => $canManageFiles,
			'projectId' => $id,
			'urlGenerator' => $this->urlGenerator,
			'addTeamMemberUrl' => $this->urlGenerator->linkToRoute('projectcheck.project.addTeamMember', ['id' => $id]),
			'canEdit' => $canEdit,
			'canChangeStatus' => $canChangeStatus,
			'canAddTeamMember' => $canManageMembers,
			'canManageMembers' => $canManageMembers,
			'canAddTimeEntry' => $canAddTimeEntry,
			'usingAdminTimeEntryOverride' => $usingAdminTimeEntryOverride,
			'canViewMemberTimeEntries' => $canViewMemberTimeEntries,
			'canViewMemberProfiles' => $canViewMemberProfiles,
			'allowedStatusTargets' => $allowedStatusTargets,
			'statusTargetsJson' => $statusTargetsJson,
			'canDelete' => $this->projectService->canUserDeleteProject($uid, $id),
			'requesttoken' => $requestToken,
			'settlementInfo' => $settlementInfo,
			'settlementReviewUrl' => $settlementReviewUrl,
			'invoicingCheckCreateUrl' => $invoicingCheckCreateUrl,
			'invoicingCheckReceivablesUrl' => $invoicingCheckReceivablesUrl,
			'invoicingCheckUnpaid' => $invoicingCheckUnpaid,
			'settlementPreviewUrl' => $this->urlGenerator->linkToRoute('projectcheck.settlement.projectPreview', ['id' => $id]),
			'settlementApplyUrl' => $this->urlGenerator->linkToRoute('projectcheck.settlement.projectApply', ['id' => $id]),
			'memberRoleUrlTemplate' => $this->urlGenerator->linkToRoute('projectcheck.project.updateTeamMemberRole', ['id' => $id, 'userId' => '__USER__']),
		]);

		return $this->configureCSP($response);
	}

	/**
	 * Resolve hourly rate for time-entry preview (server authority).
	 * Read-only GET; session + project access checks apply (see getBudgetInfo).
	 */
	#[NoAdminRequired]
	#[NoCSRFRequired]
	#[UserRateLimit(limit: 60, period: 60)]
	public function resolveHourlyRate(int $id): JSONResponse
	{
		$user = $this->userSession->getUser();
		if (!$user) {
			return new JSONResponse(['error' => $this->l->t('User not authenticated')], 401);
		}
		if (!$this->projectService->canUserAccessProject($user->getUID(), $id)) {
			return new JSONResponse(['error' => $this->l->t('Access denied')], 403);
		}

		$dateRaw = (string) $this->request->getParam('date', '');
		$targetUserId = trim((string) $this->request->getParam('user_id', $user->getUID()));
		if ($targetUserId === '') {
			$targetUserId = $user->getUID();
		}
		if ($targetUserId !== $user->getUID()) {
			return new JSONResponse(['error' => $this->l->t('Access denied')], 403);
		}

		if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateRaw) && !preg_match('/^(\d{2})\.(\d{2})\.(\d{4})$/', $dateRaw)) {
			return new JSONResponse(['error' => $this->l->t('Invalid date format')], 400);
		}
		if (preg_match('/^(\d{2})\.(\d{2})\.(\d{4})$/', $dateRaw, $m)) {
			$dateRaw = $m[3] . '-' . $m[2] . '-' . $m[1];
		}

		try {
			$preview = $this->hourlyRateService->resolvePreview($id, $targetUserId, new \DateTime($dateRaw));
			return new JSONResponse(['success' => true, 'data' => $preview]);
		} catch (RateResolutionException $e) {
			return new JSONResponse([
				'success' => false,
				'error' => RateResolutionMessage::forException($e, $this->l),
				'code' => $e->getCodeKey(),
			], 400);
		} catch (\Throwable $e) {
			return new JSONResponse(['success' => false, 'error' => $this->l->t('Could not resolve hourly rate.')], 500);
		}
	}

	/**
	 * Get budget information for a project
	 */
	#[NoAdminRequired]
	#[NoCSRFRequired]
	public function getBudgetInfo(int $id): JSONResponse
	{
		$user = $this->userSession->getUser();
		if (!$user) {
			return new JSONResponse(['error' => $this->l->t('User not authenticated')], 401);
		}

		try {
			// Capability before existence: no foreign-vs-missing oracle.
			if (!$this->projectService->canUserAccessProject($user->getUID(), $id)) {
				return new JSONResponse(['error' => $this->l->t('Access denied')], 403);
			}
			$project = $this->projectService->getProject($id);
			if (!$project) {
				return new JSONResponse(['error' => $this->l->t('Project not found')], 404);
			}

			$budgetInfo = $this->budgetService->getProjectBudgetInfo($project, $user->getUID());
			$currency = strtoupper(trim((string)$this->config->getAppValue($this->appName, 'currency', 'EUR')));
			if (preg_match('/^[A-Z]{3}$/', $currency) !== 1) {
				$currency = 'EUR';
			}

			return new JSONResponse([
				'success' => true,
				'budget' => [
					'total_budget' => $budgetInfo['total_budget'],
					'used_budget' => $budgetInfo['used_budget'],
					'remaining_budget' => $budgetInfo['remaining_budget'],
					'consumption_percentage' => $budgetInfo['consumption_percentage'],
					'warning_level' => $budgetInfo['warning_level'],
					'warning_threshold' => $budgetInfo['warning_threshold'],
					'critical_threshold' => $budgetInfo['critical_threshold'],
					'used_hours' => $budgetInfo['used_hours'],
					'remaining_hours' => $budgetInfo['remaining_hours'],
					'hours_estimated' => $budgetInfo['hours_estimated'],
					'capacity_basis' => $budgetInfo['capacity_basis'],
					'capacity_rate' => $budgetInfo['capacity_rate'],
					'total_hours' => $budgetInfo['used_hours'],
					'project_name' => $project->getName(),
					'currency' => $currency,
				]
			]);
		} catch (\Exception $e) {
			return new JSONResponse([
				'success' => false,
				'error' => $this->l->t('Could not load budget information.')
			], 500);
		}
	}

	/**
	 * Check budget impact for a time entry
	 *
	 * @param int $project_id
	 * @param float $additional_hours
	 * @param string $entry_date Optional YYYY-MM-DD (defaults to today)
	 * @return JSONResponse
	 */
	#[NoAdminRequired]
	public function checkBudgetImpact(): JSONResponse
	{
		$user = $this->userSession->getUser();
		if (!$user) {
			return new JSONResponse(['error' => $this->l->t('User not authenticated')], 401);
		}

		$projectId = (int) $this->request->getParam('project_id');
		$additionalHours = (float) $this->request->getParam('additional_hours');
		$entryDateRaw = trim((string) $this->request->getParam('entry_date', ''));

		if (!$projectId || $additionalHours <= 0) {
			return new JSONResponse(['error' => $this->l->t('Invalid parameters')], 400);
		}

		try {
			// Capability before existence: no foreign-vs-missing oracle.
			if (!$this->projectService->canUserAddTimeEntryForProject($user->getUID(), $projectId)) {
				return new JSONResponse(['error' => $this->l->t('Access denied')], 403);
			}
			$project = $this->projectService->getProject($projectId);
			if (!$project) {
				return new JSONResponse(['error' => $this->l->t('Project not found')], 404);
			}

			$entryDate = $this->parseEntryDateParam($entryDateRaw);
			if ($entryDate === null) {
				return new JSONResponse(['error' => $this->l->t('Invalid parameters')], 400);
			}

			try {
				$resolvedRate = $this->hourlyRateService->resolveForTimeEntry(
					$projectId,
					$user->getUID(),
					$entryDate
				);
			} catch (RateResolutionException $e) {
				return new JSONResponse([
					'success' => false,
					'error' => RateResolutionMessage::forException($e, $this->l),
					'code' => $e->getCodeKey(),
				], 400);
			}

			if ($resolvedRate <= 0) {
				return new JSONResponse(['error' => $this->l->t('Invalid parameters')], 400);
			}

			$impact = $this->budgetService->checkTimeEntryBudgetImpact(
				$project,
				$additionalHours,
				$resolvedRate,
				$user->getUID()
			);
			$impact['resolved_hourly_rate'] = $resolvedRate;

			return new JSONResponse([
				'success' => true,
				'impact' => $impact,
			]);
		} catch (\Exception $e) {
			return new JSONResponse([
				'success' => false,
				'error' => $this->l->t('Could not calculate budget impact.'),
			], 500);
		}
	}

	/**
	 * Parse optional YYYY-MM-DD for budget impact preview (defaults to today).
	 */
	private function parseEntryDateParam(string $raw): ?\DateTimeImmutable
	{
		if ($raw === '') {
			return new \DateTimeImmutable('today');
		}
		$dt = \DateTimeImmutable::createFromFormat('Y-m-d', $raw);
		if ($dt === false || $dt->format('Y-m-d') !== $raw) {
			return null;
		}

		return $dt;
	}

	/**
	 * Display project edit form
	 *
	 * @param int $id
	 * @return TemplateResponse
	 */
	#[NoAdminRequired]
	#[NoCSRFRequired]
	public function edit(int $id): TemplateResponse
	{
		$user = $this->userSession->getUser();
		if (!$user) {
			$response = new TemplateResponse($this->appName, 'error', $this->errorPageGuest($this->l->t('User not authenticated')), 'guest');
			return $this->configureCSP($response, 'guest');
		}

		// Capability before existence: no foreign-vs-missing oracle.
		if (!$this->projectService->canUserEditProject($user->getUID(), $id)) {
			$response = new TemplateResponse($this->appName, 'error', $this->errorPageGuest($this->l->t('Access denied')), 'guest');
			return $this->configureCSP($response, 'guest');
		}
		$project = $this->projectService->getProject($id);
		if (!$project) {
			$response = new TemplateResponse($this->appName, 'error', $this->errorPageProjects($this->l->t('Project not found')), 'guest');
			return $this->configureCSP($response, 'guest');
		}

		// Get customers for the dropdown
		$customers = $this->customerService->getCustomersForSelectForUser($user->getUID());

		// Get common stats for the sidebar
		$stats = $this->getCommonStats($this->projectService, $this->customerService, null, $user->getUID());

		$currency = strtoupper(trim((string) $this->config->getAppValue($this->appName, 'currency', 'EUR')));
		if (preg_match('/^[A-Z]{3}$/', $currency) !== 1) {
			$currency = 'EUR';
		}

		// Team management lives on the project detail page, NOT on this edit
		// form. The classic UX trap is users opening "Edit project" expecting
		// the team list to be in there. We surface a prominent callout in the
		// edit template that deep-links to the team section, including a
		// live count so people see at a glance what already exists.
		$uid = $user->getUID();
		$projectShowUrl = $this->urlGenerator->linkToRoute('projectcheck.project.show', ['id' => $id]);
		// The fragment "#team-section" mirrors the id rendered in
		// templates/project-detail.php and is part of the public navigation
		// contract for this view. Keep both in sync if either is renamed.
		$teamSectionUrl = $projectShowUrl . '#team-section';
		$teamRoster = $this->projectService->getProjectTeamGrouped($id);
		$teamMembersActiveCount = count($teamRoster['active'] ?? []);
		$teamMembersFormerCount = count($teamRoster['former'] ?? []);
		$canManageMembers = $this->projectService->canUserManageMembers($uid, $id)
			&& $project->isEditableState();

		$response = new TemplateResponse($this->appName, 'project-form', [
			'project' => $project,
			'mode' => 'edit',
			'customers' => $customers,
			'stats' => $stats,
			'indexUrl' => $this->urlGenerator->linkToRoute('projectcheck.project.index'),
			'formAction' => $this->urlGenerator->linkToRoute('projectcheck.project.updatePost', ['id' => $id]),
			'urlGenerator' => $this->urlGenerator,
			'orgCurrency' => $currency,
			'costRateModeLocked' => $this->projectService->projectHasLoggedTime($id),
			'employeesIndexUrl' => $this->urlGenerator->linkToRoute('projectcheck.employee.index'),
			'projectShowUrl' => $projectShowUrl,
			'teamSectionUrl' => $teamSectionUrl,
			'teamMembersActiveCount' => $teamMembersActiveCount,
			'teamMembersFormerCount' => $teamMembersFormerCount,
			'canManageMembers' => $canManageMembers,
			'canCreateCustomer' => $this->projectService->canUserCreateCustomer($uid),
			'customerStoreUrl' => $this->urlGenerator->linkToRoute('projectcheck.customer.store'),
			'customerCreateUrl' => $this->urlGenerator->linkToRoute('projectcheck.customer.create'),
		]);

		return $this->configureCSP($response);
	}

	/**
	 * Update project
	 *
	 * @param int $id
	 * @return RedirectResponse
	 */
	#[NoAdminRequired]
	#[UserRateLimit(limit: 60, period: 60)]
	public function update(int $id): RedirectResponse|DataResponse
	{
		$user = $this->userSession->getUser();
		if (!$user) {
			if ($this->request->getHeader('X-Requested-With') === 'XMLHttpRequest') {
				return new DataResponse($this->errorPayload($this->l->t('User not authenticated')), 401);
			}
			return new RedirectResponse($this->urlGenerator->linkToRoute('projectcheck.project.index'));
		}

		if (!$this->projectService->canUserEditProject($user->getUID(), $id)) {
			if ($this->request->getHeader('X-Requested-With') === 'XMLHttpRequest') {
				return new DataResponse($this->errorPayload($this->l->t('Access denied')), 403);
			}
			return new RedirectResponse($this->urlGenerator->linkToRoute('projectcheck.project.index', ['message' => 'error', 'error_text' => $this->l->t('Access denied')]));
		}

		// Handle method override for HTML forms
		$method = $this->request->getMethod();
		$postData = $this->request->getParam('_method');

		// If this is a POST request with _method=PUT, treat it as a PUT request
		if ($method === 'POST' && $postData === 'PUT') {
			// Continue with update logic
		} elseif ($method !== 'PUT') {
			// If it's not a PUT request and not a POST with _method=PUT, return error
			if ($this->request->getHeader('X-Requested-With') === 'XMLHttpRequest') {
				return new DataResponse($this->errorPayload($this->l->t('Method not allowed')), 405);
			}
			$url = $this->urlGenerator->linkToRoute('projectcheck.project.index', ['message' => 'error', 'error_text' => $this->l->t('Method not allowed')]);
			return new RedirectResponse($url);
		}

		try {
			$data = $this->request->getParams();

			$project = $this->projectService->updateProject($id, $data);
			try {
				$changed = array_values(array_intersect(
					array_keys($data),
					\OCA\ProjectCheck\Util\ProjectFormPayload::ALLOWED_FIELDS
				));
				$this->activityService->logProjectUpdated($user->getUID(), $project, $changed);
			} catch (\Throwable) {
			}

			// Return appropriate response based on request type
			if ($this->request->getHeader('X-Requested-With') === 'XMLHttpRequest') {
				return new DataResponse(['success' => true, 'message' => $this->l->t('Project updated successfully'), 'project' => $project->getId()]);
			}

			// Redirect to projects list with success message
			$url = $this->urlGenerator->linkToRoute('projectcheck.project.index', ['message' => 'success', 'project_name' => $project->getName()]);
			return new RedirectResponse($url);
		} catch (\Exception $e) {
			$safeError = $this->toSafeProjectErrorMessage($e, $this->l->t('Could not update project. Please check your input.'));
			// Return appropriate response based on request type
			if ($this->request->getHeader('X-Requested-With') === 'XMLHttpRequest') {
				return new DataResponse($this->errorPayload($safeError), 400);
			}

			// Stay on the edit form so the user sees what to fix (list redirects hide the cause).
			$url = $this->urlGenerator->linkToRoute('projectcheck.project.edit', [
				'id' => $id,
				'message' => 'error',
				'error_text' => $safeError,
			]);
			return new RedirectResponse($url);
		}
	}

	/**
	 * Update project via POST (for form submissions)
	 *
	 * @param int $id
	 * @return RedirectResponse|DataResponse
	 */
	#[NoAdminRequired]
	#[UserRateLimit(limit: 60, period: 60)]
	public function updatePost(int $id): RedirectResponse|DataResponse
	{
		$user = $this->userSession->getUser();
		if (!$user) {
			if ($this->request->getHeader('X-Requested-With') === 'XMLHttpRequest') {
				return new DataResponse(['error' => $this->l->t('User not authenticated')], 401);
			}
			return new RedirectResponse($this->urlGenerator->linkToRoute('projectcheck.project.index'));
		}
		if (!$this->projectService->canUserEditProject($user->getUID(), $id)) {
			if ($this->request->getHeader('X-Requested-With') === 'XMLHttpRequest') {
				return new DataResponse(['error' => $this->l->t('Access denied')], 403);
			}
			return new RedirectResponse($this->urlGenerator->linkToRoute('projectcheck.project.index', ['message' => 'error', 'error_text' => $this->l->t('Access denied')]));
		}

		try {
			$data = $this->request->getParams();
			$project = $this->projectService->updateProject($id, $data);
			try {
				$changed = array_values(array_intersect(
					array_keys($data),
					\OCA\ProjectCheck\Util\ProjectFormPayload::ALLOWED_FIELDS
				));
				$this->activityService->logProjectUpdated($user->getUID(), $project, $changed);
			} catch (\Throwable) {
			}

			// Return appropriate response based on request type
			if ($this->request->getHeader('X-Requested-With') === 'XMLHttpRequest') {
				return new DataResponse(['success' => true, 'message' => $this->l->t('Project updated successfully'), 'project' => $project->getId()]);
			}

			// Redirect to projects list with success message
			$url = $this->urlGenerator->linkToRoute('projectcheck.project.index', ['message' => 'success', 'project_name' => $project->getName()]);
			return new RedirectResponse($url);
		} catch (\Exception $e) {
			$safeError = $this->toSafeProjectErrorMessage($e, $this->l->t('Could not update project. Please check your input.'));
			// Return appropriate response based on request type
			if ($this->request->getHeader('X-Requested-With') === 'XMLHttpRequest') {
				return new DataResponse(['error' => $safeError], 400);
			}

			$url = $this->urlGenerator->linkToRoute('projectcheck.project.edit', [
				'id' => $id,
				'message' => 'error',
				'error_text' => $safeError,
			]);
			return new RedirectResponse($url);
		}
	}

	/**
	 * Delete project
	 *
	 * @param int $id
	 * @return RedirectResponse|DataResponse
	 */
	#[NoAdminRequired]
	#[UserRateLimit(limit: 20, period: 60)]
	public function delete(int $id): RedirectResponse|DataResponse
	{
		$user = $this->userSession->getUser();
		if (!$user) {
			if ($this->request->getHeader('X-Requested-With') === 'XMLHttpRequest') {
				return new DataResponse($this->errorPayload($this->l->t('User not authenticated')), 401);
			}
			return new RedirectResponse($this->urlGenerator->linkToRoute('projectcheck.project.index'));
		}

		// Check if user can delete this project
		if (!$this->projectService->canUserDeleteProject($user->getUID(), $id)) {
			if ($this->request->getHeader('X-Requested-With') === 'XMLHttpRequest') {
				return new DataResponse($this->errorPayload($this->l->t('Access denied')), 403);
			}
			return new RedirectResponse($this->urlGenerator->linkToRoute('projectcheck.project.index', ['message' => 'error', 'error_text' => $this->l->t('Access denied')]));
		}

		// Handle method override for HTML forms
		$method = $this->request->getMethod();
		$postData = $this->request->getParam('_method');

		// If this is a POST request with _method=DELETE, treat it as a DELETE request
		if ($method === 'POST' && $postData === 'DELETE') {
			// Continue with delete logic
		} elseif ($method !== 'DELETE') {
			// If it's not a DELETE request and not a POST with _method=DELETE, redirect with error
			if ($this->request->getHeader('X-Requested-With') === 'XMLHttpRequest') {
				return new DataResponse($this->errorPayload($this->l->t('Method not allowed')), 405);
			}
			$url = $this->urlGenerator->linkToRoute('projectcheck.project.index', ['message' => 'error', 'error_text' => $this->l->t('Method not allowed')]);
			return new RedirectResponse($url);
		}

		return $this->finishProjectDeletionResponse($id, $user->getUID());
	}

	/**
	 * Delete project via POST (deletion modal / forms — reliable CSRF with requesttoken body).
	 *
	 * @param int $id
	 * @return DataResponse
	 */
	#[NoAdminRequired]
	#[UserRateLimit(limit: 20, period: 60)]
	public function deletePost(int $id): DataResponse
	{
		$user = $this->userSession->getUser();
		if (!$user) {
			return new DataResponse($this->errorPayload($this->l->t('User not authenticated')), 401);
		}
		if (!$this->projectService->canUserDeleteProject($user->getUID(), $id)) {
			return new DataResponse($this->errorPayload($this->l->t('Access denied')), 403);
		}

		$response = $this->finishProjectDeletionResponse($id, $user->getUID());
		if ($response instanceof DataResponse) {
			return $response;
		}

		return new DataResponse($this->errorPayload($this->l->t('Could not delete project.')), 400);
	}

	/**
	 * @return DataResponse|RedirectResponse
	 */
	private function finishProjectDeletionResponse(int $id, string $uid): DataResponse|RedirectResponse
	{
		try {
			$project = $this->projectService->getProject($id);
			if (!$project) {
				throw new \Exception('Project not found');
			}
			$impact = $this->deletionService->getProjectDeletionImpact($id);

			$this->purgeProjectFilesForDeletion($id, $uid);
			$this->projectService->deleteProject($id);

			try {
				$this->activityService->logProjectDeleted($uid, $project, $impact);
			} catch (\Throwable $activityError) {
				// Deletion succeeded; activity stream failure must not roll back UX.
			}

			if ($this->request->getHeader('X-Requested-With') === 'XMLHttpRequest') {
				return new DataResponse(['success' => true, 'message' => $this->l->t('Project deleted successfully')]);
			}

			$url = $this->urlGenerator->linkToRoute('projectcheck.project.index', ['message' => 'success', 'deleted' => 'true']);
			return new RedirectResponse($url);
		} catch (\Throwable $e) {
			$message = $this->mapProjectDeletionError($e);
			if ($this->request->getHeader('X-Requested-With') === 'XMLHttpRequest') {
				$status = $message === $this->l->t('Project not found') ? 404 : 400;
				return new DataResponse($this->errorPayload($message), $status);
			}

			$url = $this->urlGenerator->linkToRoute('projectcheck.project.index', ['message' => 'error', 'error_text' => $message]);
			return new RedirectResponse($url);
		}
	}

	/**
	 * Remove uploaded files before deleting the project row (storage + DB metadata).
	 */
	private function purgeProjectFilesForDeletion(int $projectId, string $uid): void
	{
		try {
			$files = $this->projectFileService->listFiles($projectId, $uid);
		} catch (\Throwable $e) {
			return;
		}
		foreach ($files as $file) {
			try {
				$this->projectFileService->deleteFile($projectId, $file->getId(), $uid);
			} catch (\Throwable $e) {
				// Best-effort; DB project delete must not be blocked by a single file.
			}
		}
	}

	private function mapProjectDeletionError(\Throwable $e): string
	{
		if ($e->getMessage() === 'Project not found') {
			return $this->l->t('Project not found');
		}

		return $this->l->t('Could not delete project.');
	}

	/**
	 * Change project status (PUT; body must be JSON or url-encoded — not multipart)
	 *
	 * @param int $id
	 * @return RedirectResponse|DataResponse
	 */
	#[NoAdminRequired]
	#[UserRateLimit(limit: 60, period: 60)]
	public function changeStatus(int $id): RedirectResponse|DataResponse
	{
		return $this->mutateProjectStatus($id);
	}

	/**
	 * Change project status via POST (browser FormData / standard PHP $_POST parsing)
	 *
	 * @param int $id
	 * @return RedirectResponse|DataResponse
	 */
	#[NoAdminRequired]
	#[UserRateLimit(limit: 60, period: 60)]
	public function changeStatusPost(int $id): RedirectResponse|DataResponse
	{
		return $this->mutateProjectStatus($id);
	}

	/**
	 * Shared handler for PUT and POST project status changes.
	 *
	 * Nextcloud's IRequest does not merge multipart/form-data into parameters for PUT;
	 * the UI therefore uses POST for form submissions. PUT remains for API-style callers
	 * sending application/x-www-form-urlencoded or application/json bodies.
	 *
	 * @param int $id
	 * @return RedirectResponse|DataResponse
	 */
	private function mutateProjectStatus(int $id): RedirectResponse|DataResponse
	{
		$user = $this->userSession->getUser();
		if (!$user) {
			if ($this->request->getHeader('X-Requested-With') === 'XMLHttpRequest') {
				return new DataResponse($this->errorPayload($this->l->t('User not authenticated')), 401);
			}
			return new RedirectResponse($this->urlGenerator->linkToRoute('projectcheck.project.index'));
		}
		if (!$this->projectService->canUserChangeProjectStatus($user->getUID(), $id)) {
			if ($this->request->getHeader('X-Requested-With') === 'XMLHttpRequest') {
				return new DataResponse($this->errorPayload($this->l->t('Access denied')), 403);
			}
			return new RedirectResponse($this->urlGenerator->linkToRoute('projectcheck.project.index', ['message' => 'error', 'error_text' => $this->l->t('Access denied')]));
		}

		$status = $this->request->getParam('status');
		if (!is_string($status) || trim($status) === '') {
			if ($this->request->getHeader('X-Requested-With') === 'XMLHttpRequest') {
				return new DataResponse($this->errorPayload($this->l->t('Please select a status.')), 400);
			}
			$url = $this->urlGenerator->linkToRoute('projectcheck.project.index', ['message' => 'error', 'error_text' => $this->l->t('Please select a status.')]);
			return new RedirectResponse($url);
		}

		try {
			$projectBefore = $this->projectService->getProject($id);
			$previousStatus = $projectBefore !== null ? (string) $projectBefore->getStatus() : '';

			$reasonRaw = $this->request->getParam('reason');
			$reason = is_string($reasonRaw) ? trim(strip_tags($reasonRaw)) : '';
			if ($reason !== '') {
				if (function_exists('mb_strlen') && mb_strlen($reason, 'UTF-8') > 2000) {
					$reason = mb_substr($reason, 0, 2000, 'UTF-8');
				} elseif (strlen($reason) > 2000) {
					$reason = substr($reason, 0, 2000);
				}
			}

			$project = $this->projectService->changeProjectStatus($id, $status);

			if ($projectBefore !== null) {
				try {
					$this->activityService->logProjectStatusChanged(
						$user->getUID(),
						$project,
						$previousStatus,
						(string) $project->getStatus(),
						$reason !== '' ? $reason : null
					);
				} catch (\Throwable) {
					// Status is already persisted; activity feed is best-effort audit only.
				}
			}

			if ($this->request->getHeader('X-Requested-With') === 'XMLHttpRequest') {
				return new DataResponse([
					'success' => true,
					'message' => $this->l->t('Project status updated successfully'),
				]);
			}

			$url = $this->urlGenerator->linkToRoute('projectcheck.project.index', ['message' => 'success', 'status_updated' => 'true']);
			return new RedirectResponse($url);
		} catch (\Exception $e) {
			$userMessage = $this->localizeProjectStatusChangeError($e);
			if ($this->request->getHeader('X-Requested-With') === 'XMLHttpRequest') {
				return new DataResponse($this->errorPayload($userMessage), 400);
			}

			$url = $this->urlGenerator->linkToRoute('projectcheck.project.index', ['message' => 'error', 'error_text' => $userMessage]);
			return new RedirectResponse($url);
		}
	}

	/**
	 * Map service-layer English exceptions to localized, user-safe messages (no raw internals).
	 */
	private function localizeProjectStatusChangeError(\Exception $e): string
	{
		$raw = trim($e->getMessage());
		if ($raw === 'Project not found') {
			return $this->l->t('Project not found');
		}
		if ($raw === 'Invalid status value') {
			return $this->l->t('The selected status is not valid.');
		}
		if ($raw === 'User not authenticated') {
			return $this->l->t('User not authenticated');
		}
		if (preg_match('/^Invalid status transition from /', $raw) === 1) {
			return $this->l->t('This status change is not allowed for the current project state.');
		}

		return $this->l->t('Could not change project status.');
	}

	/**
	 * Get project team members
	 *
	 * @param int $id
	 * @return DataResponse
	 */
	#[NoAdminRequired]
	public function getTeamMembers(int $id): DataResponse
	{
		$user = $this->userSession->getUser();
		if (!$user) {
			return new DataResponse(['error' => $this->l->t('User not authenticated')], 401);
		}
		if (!$this->projectService->canUserAccessProject($user->getUID(), $id)) {
			return new DataResponse(['error' => $this->l->t('Access denied')], 403);
		}

		try {
			// Pre-existing bug fixed: mapProjectMembersToRoster() requires the project's
			// cost-rate mode to decide whether to emit per-member rate history. Without it
			// the call raised a TypeError before any data was returned.
			$project = $this->projectService->getProject($id);
			$mode = $project !== null ? (string) $project->getCostRateMode() : CostRateMode::DEFAULT;
			$g = $this->projectService->getProjectTeamGrouped($id);
			$rosterA = $this->mapProjectMembersToRoster($id, $g['active'], false, $mode);
			$rosterF = $this->mapProjectMembersToRoster($id, $g['former'], true, $mode);

			return new DataResponse([
				'success' => true,
				'teamMembers' => $rosterA,
				'teamMembersFormer' => $rosterF,
			]);
		} catch (\Exception $e) {
			// Removed logger call
			return new DataResponse(['error' => $this->l->t('Could not load team members.')], 400);
		}
	}

	/**
	 * Search assignable users for a project (modal autocomplete).
	 *
	 * Rate-limited because this endpoint can be used to enumerate users
	 * across the directory; the cap supports live typing while blocking
	 * scripted enumeration.
	 */
	#[NoAdminRequired]
	#[NoCSRFRequired]
	#[UserRateLimit(limit: 60, period: 60)]
	public function searchAssignableUsers(int $id): JSONResponse
	{
		$user = $this->userSession->getUser();
		if (!$user) {
			return new JSONResponse(['error' => $this->l->t('User not authenticated')], 401);
		}
		// Capability before existence: no foreign-vs-missing oracle.
		if (!$this->projectService->canUserManageMembers($user->getUID(), $id)) {
			return new JSONResponse(['error' => $this->l->t('Access denied')], 403);
		}
		$project = $this->projectService->getProject($id);
		if ($project === null) {
			return new JSONResponse(['error' => $this->l->t('Project not found')], 404);
		}
		if (!$project->isEditableState()) {
			return new JSONResponse(['error' => $this->l->t('Cannot change the team for a completed, cancelled, or archived project')], 403);
		}

		$q = trim((string)$this->request->getParam('q', ''));
		if (mb_strlen($q) < 2) {
			return new JSONResponse(['success' => true, 'items' => []]);
		}
		$q = mb_substr($q, 0, 120);

		$activeTeam = $this->projectService->getProjectTeamGrouped($id)['active'] ?? [];
		$activeUids = [];
		foreach ($activeTeam as $member) {
			if ($member instanceof ProjectMember) {
				$activeUids[(string)$member->getUserId()] = true;
			}
		}

		try {
			$byId = $this->userManager->search($q, 20, 0);
			$byName = $this->userManager->searchDisplayName($q, 20, 0);
		} catch (\Throwable $e) {
			return new JSONResponse(['error' => $this->l->t('User search failed. Check your connection and try again.')], 500);
		}
		$merged = [];
		foreach (array_merge($byId, $byName) as $candidate) {
			if (!($candidate instanceof \OCP\IUser)) {
				continue;
			}
			if (method_exists($candidate, 'isEnabled') && !$candidate->isEnabled()) {
				continue;
			}
			$uid = $candidate->getUID();
			if ($uid === '' || isset($activeUids[$uid]) || isset($merged[$uid])) {
				continue;
			}
			$display = trim((string)$candidate->getDisplayName());
			$label = $display !== '' && $display !== $uid ? $display . ' (' . $uid . ')' : $uid;
			$merged[$uid] = [
				'uid' => $uid,
				'displayName' => $display !== '' ? $display : $uid,
				'label' => $label,
			];
		}

		return new JSONResponse(['success' => true, 'items' => array_values($merged)]);
	}

	/**
	 * Add team member to project
	 *
	 * @param int $id
	 * @return DataResponse
	 */
	#[NoAdminRequired]
	#[UserRateLimit(limit: 60, period: 60)]
	public function addTeamMember(int $id): DataResponse
	{
		$user = $this->userSession->getUser();
		if (!$user) {
			return new DataResponse(['error' => $this->l->t('User not authenticated')], 401);
		}
		// Capability before existence: no foreign-vs-missing oracle.
		if (!$this->projectService->canUserManageMembers($user->getUID(), $id)) {
			return new DataResponse(['error' => $this->l->t('Access denied')], 403);
		}
		$project = $this->projectService->getProject($id);
		if ($project === null) {
			return new DataResponse(['error' => $this->l->t('Project not found')], 404);
		}
		if (!$project->isEditableState()) {
			return new DataResponse(['error' => $this->l->t('Cannot change the team for a completed, cancelled, or archived project')], 403);
		}

		try {
			$userId = trim((string)$this->request->getParam('user_id', ''));
			$role = \OCA\ProjectCheck\Service\ProjectService::DEFAULT_MEMBER_ROLE;
			$hourlyRateRaw = $this->request->getParam('hourly_rate');
			$hourlyRate = null;
			if ($hourlyRateRaw !== null && $hourlyRateRaw !== '') {
				if (!is_numeric($hourlyRateRaw)) {
					return new DataResponse(['error' => $this->l->t('Hourly rate must be a non-negative number')], 400);
				}
				$hourlyRate = (float)$hourlyRateRaw;
				if ($hourlyRate < 0) {
					return new DataResponse(['error' => $this->l->t('Hourly rate must be a non-negative number')], 400);
				}
			}

			if ($userId === '') {
				return new DataResponse(['error' => $this->l->t('Invalid parameters')], 400);
			}

			if ($project->getCostRateMode() === CostRateMode::PROJECT_MEMBER) {
				if ($hourlyRate === null || $hourlyRate <= 0) {
					return new DataResponse([
						'error' => $this->l->t('Enter an hourly rate for this person before adding them to the project.'),
					], 400);
				}
			}

			$member = $this->projectService->addTeamMember($id, $userId, $role, $hourlyRate);

			return new DataResponse([
				'success' => true,
				'member' => $member,
				'message' => $this->l->t('Team member added successfully'),
			]);
		} catch (\Exception $e) {
			// Removed logger call
			return new DataResponse(['error' => $this->l->t('Could not add team member.')], 400);
		}
	}

	/**
	 * Add all assignable (enabled, non-member) users to a project.
	 */
	#[NoAdminRequired]
	#[UserRateLimit(limit: 10, period: 60)]
	public function addAllTeamMembers(int $id): DataResponse
	{
		$user = $this->userSession->getUser();
		if (!$user) {
			return new DataResponse(['error' => $this->l->t('User not authenticated')], 401);
		}
		// Capability before existence: no foreign-vs-missing oracle.
		if (!$this->projectService->canUserManageMembers($user->getUID(), $id)) {
			return new DataResponse(['error' => $this->l->t('Access denied')], 403);
		}
		$project = $this->projectService->getProject($id);
		if ($project === null) {
			return new DataResponse(['error' => $this->l->t('Project not found')], 404);
		}
		if (!$project->isEditableState()) {
			return new DataResponse(['error' => $this->l->t('Cannot change the team for a completed, cancelled, or archived project')], 403);
		}
		if ($project->getCostRateMode() === CostRateMode::PROJECT_MEMBER) {
			return new DataResponse([
				'error' => $this->l->t('Add each person individually with their rate when using per-person project pricing.'),
			], 400);
		}

		$activeTeam = $this->projectService->getProjectTeamGrouped($id)['active'] ?? [];
		$activeUids = [];
		foreach ($activeTeam as $member) {
			if ($member instanceof ProjectMember) {
				$activeUids[(string)$member->getUserId()] = true;
			}
		}

		$batchSize = 500;
		$offset = 0;
		$addedCount = 0;
		$skippedCount = 0;
		$seenUids = [];

		try {
			do {
				$candidates = $this->userManager->search('', $batchSize, $offset);
				if (!is_array($candidates) || $candidates === []) {
					break;
				}

				foreach ($candidates as $candidate) {
					if (!($candidate instanceof \OCP\IUser)) {
						continue;
					}

					$uid = trim((string)$candidate->getUID());
					if ($uid === '' || isset($seenUids[$uid])) {
						continue;
					}
					$seenUids[$uid] = true;

					if (isset($activeUids[$uid])) {
						$skippedCount++;
						continue;
					}
					if (method_exists($candidate, 'isEnabled') && !$candidate->isEnabled()) {
						$skippedCount++;
						continue;
					}

					try {
						$this->projectService->addTeamMember($id, $uid, \OCA\ProjectCheck\Service\ProjectService::DEFAULT_MEMBER_ROLE, null);
						$activeUids[$uid] = true;
						$addedCount++;
					} catch (\Exception $e) {
						$skippedCount++;
					}
				}

				$offset += $batchSize;
			} while (count($candidates) === $batchSize);
		} catch (\Throwable $e) {
			return new DataResponse(['error' => $this->l->t('Could not add all users to the project')], 400);
		}

		return new DataResponse([
			'success' => true,
			'added_count' => $addedCount,
			'skipped_count' => $skippedCount,
			'message' => $this->l->t('Added %d users to the project', [$addedCount]),
		]);
	}

	/**
	 * Update team member
	 *
	 * @param int $id
	 * @param string $userId
	 * @return DataResponse
	 */
	#[NoAdminRequired]
	#[UserRateLimit(limit: 60, period: 60)]
	public function updateTeamMember(int $id, string $userId): DataResponse
	{
		$user = $this->userSession->getUser();
		if (!$user) {
			return new DataResponse(['error' => $this->l->t('User not authenticated')], 401);
		}
		// Capability before existence: no foreign-vs-missing oracle.
		if (!$this->projectService->canUserManageMembers($user->getUID(), $id)) {
			return new DataResponse(['error' => $this->l->t('Access denied')], 403);
		}
		$project = $this->projectService->getProject($id);
		if ($project === null) {
			return new DataResponse(['error' => $this->l->t('Project not found')], 404);
		}
		if (!$project->isEditableState()) {
			return new DataResponse(['error' => $this->l->t('Cannot change the team for a completed, cancelled, or archived project')], 403);
		}

		try {
			$targetUserId = trim($userId);
			$role = \OCA\ProjectCheck\Service\ProjectService::DEFAULT_MEMBER_ROLE;
			$hourlyRateRaw = $this->request->getParam('hourly_rate');
			$hourlyRate = null;
			if ($hourlyRateRaw !== null && $hourlyRateRaw !== '') {
				if (!is_numeric($hourlyRateRaw)) {
					return new DataResponse(['error' => $this->l->t('Hourly rate must be a non-negative number')], 400);
				}
				$hourlyRate = (float)$hourlyRateRaw;
				if ($hourlyRate < 0) {
					return new DataResponse(['error' => $this->l->t('Hourly rate must be a non-negative number')], 400);
				}
			}
			if ($targetUserId === '') {
				return new DataResponse(['error' => $this->l->t('Invalid parameters')], 400);
			}

			if ($project->getCostRateMode() === CostRateMode::PROJECT_MEMBER) {
				$effectiveFrom = trim((string) $this->request->getParam('effective_from', ''));
				if ($effectiveFrom === '') {
					$effectiveFrom = gmdate('Y-m-d');
				}
				if (preg_match('/^(\d{2})\.(\d{2})\.(\d{4})$/', $effectiveFrom, $m)) {
					$effectiveFrom = $m[3] . '-' . $m[2] . '-' . $m[1];
				}
				if ($hourlyRate === null || $hourlyRate <= 0) {
					return new DataResponse(['error' => $this->l->t('Hourly rate must be a positive number')], 400);
				}
				$this->projectService->appendTeamMemberRate($id, $targetUserId, $hourlyRate, $effectiveFrom, $user->getUID());
				$member = $this->projectService->getActiveProjectMember($id, $targetUserId);
				return new DataResponse([
					'success' => true,
					'member' => $member,
					'message' => $this->l->t('Rate saved. Past time entries keep their previous rate.'),
				]);
			}

			// Preserve the member's current role across the remove + re-add rate
			// update — otherwise every rate edit would silently demote a
			// project manager back to Member (settlement feature, spec D5a).
			$existingMember = $this->projectService->getActiveProjectMember($id, $targetUserId);
			if ($existingMember !== null) {
				$role = \OCA\ProjectCheck\Util\ProjectMemberRole::normalize($existingMember->getRole());
			}

			$this->projectService->removeTeamMember($id, $targetUserId);
			$member = $this->projectService->addTeamMember($id, $targetUserId, $role, $hourlyRate);

			return new DataResponse([
				'success' => true,
				'member' => $member,
				'message' => $this->l->t('Team member updated successfully'),
			]);
		} catch (\Exception $e) {
			// Removed logger call
			return new DataResponse(['error' => $this->l->t('Could not update team member.')], 400);
		}
	}

	/**
	 * Change a team member's project role (Member ↔ Manager, spec §7.4).
	 *
	 * Gated by canUserManageMembers (creator / global admin — D5c). Unlike
	 * team composition changes this is allowed in any project state: finance
	 * catch-up on completed projects may still need a manager.
	 */
	#[NoAdminRequired]
	#[UserRateLimit(limit: 60, period: 60)]
	public function updateTeamMemberRole(int $id, string $userId): DataResponse
	{
		$user = $this->userSession->getUser();
		if (!$user) {
			return new DataResponse(['error' => $this->l->t('User not authenticated')], 401);
		}
		// Capability before existence: no foreign-vs-missing oracle.
		if (!$this->projectService->canUserManageMembers($user->getUID(), $id)) {
			return new DataResponse(['error' => $this->l->t('Access denied')], 403);
		}
		$project = $this->projectService->getProject($id);
		if ($project === null) {
			return new DataResponse(['error' => $this->l->t('Project not found')], 404);
		}

		// Reject anything that is not literally a known role (case-insensitive).
		// normalize() alone would silently accept garbage as "Member" — the spec
		// requires an explicit 400 for invalid roles (§7.4).
		$rawRole = trim((string) $this->request->getParam('role', ''));
		$role = \OCA\ProjectCheck\Util\ProjectMemberRole::normalize($rawRole);
		if ($rawRole === '' || strcasecmp($rawRole, $role) !== 0) {
			return new DataResponse(['error' => $this->l->t('Invalid parameters')], 400);
		}

		try {
			$existing = $this->projectService->getActiveProjectMember($id, trim($userId));
			if ($existing === null) {
				return new DataResponse(['error' => $this->l->t('Team member not found')], 404);
			}
			$previousRole = \OCA\ProjectCheck\Util\ProjectMemberRole::normalize($existing->getRole());
			if ($previousRole === $role) {
				return new DataResponse([
					'success' => true,
					'member' => $existing,
					'message' => $this->l->t('Team member updated successfully'),
				]);
			}

			$member = $this->projectService->updateTeamMemberRole($id, trim($userId), $role);
			$this->activityService->logMemberRoleChanged($user->getUID(), $member, $previousRole);

			return new DataResponse([
				'success' => true,
				'member' => $member,
				'message' => $role === \OCA\ProjectCheck\Util\ProjectMemberRole::MANAGER
					? $this->l->t('%s is now a project manager and can mark hours as invoiced or paid for this project.', [$member->getUserId()])
					: $this->l->t('%s is now a regular member and can no longer settle hours for this project.', [$member->getUserId()]),
			]);
		} catch (\Exception $e) {
			return new DataResponse(['error' => $this->l->t('Could not update team member.')], 400);
		}
	}

	/**
	 * Remove team member from project
	 *
	 * @param int $id
	 * @param string $userId
	 * @return DataResponse
	 */
	#[NoAdminRequired]
	#[UserRateLimit(limit: 60, period: 60)]
	public function removeTeamMember(int $id, string $userId): DataResponse
	{
		$user = $this->userSession->getUser();
		if (!$user) {
			return new DataResponse(['error' => $this->l->t('User not authenticated')], 401);
		}
		// Capability before existence: no foreign-vs-missing oracle.
		if (!$this->projectService->canUserManageMembers($user->getUID(), $id)) {
			return new DataResponse(['error' => $this->l->t('Access denied')], 403);
		}
		$project = $this->projectService->getProject($id);
		if ($project === null) {
			return new DataResponse(['error' => $this->l->t('Project not found')], 404);
		}
		if (!$project->isEditableState()) {
			return new DataResponse(['error' => $this->l->t('Cannot change the team for a completed, cancelled, or archived project')], 403);
		}

		return $this->executeRemoveTeamMember($id, $userId);
	}

	/**
	 * Remove team member via POST (deletion modal — CSRF-safe).
	 *
	 * @param int $id Project ID
	 * @param string $userId Member user ID
	 * @return DataResponse
	 */
	#[NoAdminRequired]
	#[UserRateLimit(limit: 60, period: 60)]
	public function removeTeamMemberPost(int $id, string $userId): DataResponse
	{
		$user = $this->userSession->getUser();
		if (!$user) {
			return new DataResponse(['error' => $this->l->t('User not authenticated')], 401);
		}
		// Capability before existence: no foreign-vs-missing oracle.
		if (!$this->projectService->canUserManageMembers($user->getUID(), $id)) {
			return new DataResponse(['error' => $this->l->t('Access denied')], 403);
		}
		$project = $this->projectService->getProject($id);
		if ($project === null) {
			return new DataResponse(['error' => $this->l->t('Project not found')], 404);
		}
		if (!$project->isEditableState()) {
			return new DataResponse(['error' => $this->l->t('Cannot change the team for a completed, cancelled, or archived project')], 403);
		}

		$response = $this->executeRemoveTeamMember($id, $userId);
		return $response instanceof DataResponse ? $response : new DataResponse(['error' => $this->l->t('Could not remove team member.')], 400);
	}

	/**
	 * @return DataResponse
	 */
	private function executeRemoveTeamMember(int $id, string $userId): DataResponse
	{
		try {
			$targetUserId = trim($userId);
			if ($targetUserId === '') {
				return new DataResponse(['error' => $this->l->t('Invalid parameters')], 400);
			}
			$this->projectService->removeTeamMember($id, $targetUserId);

			return new DataResponse([
				'success' => true,
				'message' => $this->l->t('Team member removed successfully'),
			]);
		} catch (\Exception $e) {
			return new DataResponse(['error' => $this->l->t('Could not remove team member.')], 400);
		}
	}

	/**
	 * Search projects
	 *
	 * @return DataResponse
	 */
	#[NoAdminRequired]
	#[UserRateLimit(limit: 60, period: 60)]
	public function search(): DataResponse
	{
		$user = $this->userSession->getUser();
		if (!$user) {
			return new DataResponse(['error' => $this->l->t('User not authenticated')], 401);
		}

		try {
			$query = $this->request->getParam('q', '');
			$filters = ['search' => $query];
			$projects = $this->projectService->getUserScopedProjects($user->getUID(), $filters);

			return new DataResponse([
				'success' => true,
				'projects' => $projects,
			]);
		} catch (\Exception $e) {
			// Removed logger call
			return new DataResponse(['error' => $this->l->t('Could not search projects.')], 400);
		}
	}

	/**
	 * Filter projects
	 *
	 * @return DataResponse
	 */
	#[NoAdminRequired]
	#[UserRateLimit(limit: 60, period: 60)]
	public function filter(): DataResponse
	{
		$user = $this->userSession->getUser();
		if (!$user) {
			return new DataResponse(['error' => $this->l->t('User not authenticated')], 401);
		}

		try {
			$filters = $this->request->getParams();
			$projects = $this->projectService->getUserScopedProjects($user->getUID(), $filters);

			return new DataResponse([
				'success' => true,
				'projects' => $projects,
			]);
		} catch (\Exception $e) {
			// Removed logger call
			return new DataResponse(['error' => $this->l->t('Could not filter projects.')], 400);
		}
	}

	/**
	 * API endpoint for project list
	 *
	 * @return DataResponse
	 */
	#[NoAdminRequired]
	#[NoCSRFRequired]
	public function apiIndex(): DataResponse
	{
		$user = $this->userSession->getUser();
		if (!$user) {
			return new DataResponse($this->errorPayload($this->l->t('User not authenticated')), 401);
		}

		try {
			$filters = $this->request->getParams();
			$projects = $this->projectService->getUserScopedProjects($user->getUID(), $filters);

			// Additive picker fields (MemoCheck refcard lookup, 2026-12-11):
			// entities serialize id-only here, so map the label fields
			// clients need to search/display without per-project round-trips.
			$projects = array_map(static function ($p) {
				if (is_object($p)) {
					return [
						'id' => $p->getId(),
						'name' => $p->getName(),
						'status' => $p->getStatus(),
						'customerName' => $p->getCustomerName(),
					];
				}
				return [
					'id' => $p['id'] ?? null,
					'name' => $p['name'] ?? null,
					'status' => $p['status'] ?? null,
					'customerName' => $p['customerName'] ?? ($p['customer_name'] ?? null),
				];
			}, $projects);

			return new DataResponse([
				'success' => true,
				'projects' => $projects,
			]);
		} catch (\Exception $e) {
			// Removed logger call
			return new DataResponse($this->errorPayload($this->l->t('Could not load projects.')), 400);
		}
	}

	/**
	 * API endpoint for creating project
	 *
	 * @return DataResponse
	 */
	#[NoAdminRequired]
	#[UserRateLimit(limit: 30, period: 60)]
	public function apiStore(): DataResponse
	{
		$user = $this->userSession->getUser();
		if (!$user) {
			return new DataResponse($this->errorPayload($this->l->t('User not authenticated')), 401);
		}

		if (!$this->projectService->canUserCreateProject($user->getUID())) {
			return new DataResponse($this->errorPayload($this->l->t('Access denied')), 403);
		}

		try {
			$data = $this->request->getParams();
			$nonce = null;
			if (isset($data['pc_form_nonce']) && is_string($data['pc_form_nonce'])) {
				$nonce = $data['pc_form_nonce'];
			} elseif (isset($data['idempotencyKey']) && is_string($data['idempotencyKey'])) {
				$nonce = $data['idempotencyKey'];
			} else {
				$header = $this->request->getHeader('Idempotency-Key');
				$nonce = is_string($header) && $header !== '' ? $header : null;
			}
			$uid = $user->getUID();
			$projectId = $this->formSubmitIdempotency->rememberCreate($uid, $nonce, function () use ($data, $uid): int {
				$created = $this->projectService->createProject($data);
				try {
					$this->activityService->logProjectCreated($uid, $created);
				} catch (\Throwable) {
				}
				return (int) $created->getId();
			}, $this->createPayloadFingerprint($data));
			$project = $this->projectService->getProject($projectId);
			if ($project === null) {
				throw new \RuntimeException('Project not found after create');
			}

			return new DataResponse([
				'success' => true,
				'project' => $project,
				'message' => $this->l->t('Project created successfully')
			]);
		} catch (IdempotencyConflictException $e) {
			return new DataResponse($this->errorPayload(
				$this->l->t('This idempotency key was already used with different data.')
			), 409);
		} catch (\Exception $e) {
			return new DataResponse($this->errorPayload($this->toSafeProjectErrorMessage($e, $this->l->t('Could not create project. Please check your input.'))), 400);
		}
	}

	/**
	 * API endpoint for getting project
	 *
	 * @param int $id
	 * @return DataResponse
	 */
	#[NoAdminRequired]
	#[NoCSRFRequired]
	public function apiShow(int $id): DataResponse
	{
		$user = $this->userSession->getUser();
		if (!$user) {
			return new DataResponse($this->errorPayload($this->l->t('User not authenticated')), 401);
		}
		if (!$this->projectService->canUserAccessProject($user->getUID(), $id)) {
			return new DataResponse($this->errorPayload($this->l->t('Access denied')), 403);
		}

		try {
			$project = $this->projectService->getProject($id);
			if (!$project) {
				return new DataResponse($this->errorPayload($this->l->t('Project not found')), 404);
			}

			$teamMembers = $this->projectService->getProjectTeam($id);

			return new DataResponse([
				'success' => true,
				'project' => $project,
				'teamMembers' => $teamMembers,
			]);
		} catch (\Exception $e) {
			// Removed logger call
			return new DataResponse($this->errorPayload($this->l->t('Could not load project details.')), 400);
		}
	}

	/**
	 * API endpoint for updating project
	 *
	 * @param int $id
	 * @return DataResponse
	 */
	#[NoAdminRequired]
	#[UserRateLimit(limit: 60, period: 60)]
	public function apiUpdate(int $id): DataResponse
	{
		$user = $this->userSession->getUser();
		if (!$user) {
			return new DataResponse($this->errorPayload($this->l->t('User not authenticated')), 401);
		}
		$uid = $user->getUID();
		if (!$this->projectService->canUserAccessProject($uid, $id)) {
			return new DataResponse($this->errorPayload($this->l->t('Access denied')), 403);
		}

		$raw = $this->request->getParams();
		try {
			$staged = $this->extractProjectApiUpdatePayload($raw);
		} catch (\InvalidArgumentException $e) {
			return new DataResponse(
				$this->errorPayload($this->toSafeProjectErrorMessage($e, $this->l->t('Could not update project. Please check your input.'))),
				400
			);
		}
		if ($staged === []) {
			return new DataResponse($this->errorPayload($this->l->t('No update data')), 400);
		}

		$isStatusOnly = count($staged) === 1 && \array_key_exists('status', $staged);
		if ($isStatusOnly) {
			if (!$this->projectService->canUserChangeProjectStatus($uid, $id)) {
				return new DataResponse($this->errorPayload($this->l->t('Access denied')), 403);
			}
			try {
				$this->projectService->changeProjectStatus($id, (string)$staged['status']);
				$project = $this->projectService->getProject($id);
				if (!$project) {
					return new DataResponse($this->errorPayload($this->l->t('Project not found')), 404);
				}
				return new DataResponse([
					'success' => true,
					'project' => $project,
					'message' => $this->l->t('Project updated successfully'),
				]);
			} catch (\Exception $e) {
				return new DataResponse($this->errorPayload($this->l->t('Could not update project status.')), 400);
			}
		}

		if (!$this->projectService->canUserEditProject($uid, $id)) {
			return new DataResponse($this->errorPayload($this->l->t('Access denied')), 403);
		}

		try {
			$project = $this->projectService->updateProject($id, $staged);
			try {
				$changed = array_values(array_intersect(
					array_keys($staged),
					\OCA\ProjectCheck\Util\ProjectFormPayload::ALLOWED_FIELDS
				));
				$this->activityService->logProjectUpdated($uid, $project, $changed);
			} catch (\Throwable) {
			}

			return new DataResponse([
				'success' => true,
				'project' => $project,
				'message' => $this->l->t('Project updated successfully')
			]);
		} catch (\Exception $e) {
			return new DataResponse($this->errorPayload($this->toSafeProjectErrorMessage($e, $this->l->t('Could not update project. Please check your input.'))), 400);
		}
	}

	/**
	 * @param array<string, mixed> $raw
	 * @return array<string, mixed>
	 */
	private function extractProjectApiUpdatePayload(array $raw): array
	{
		return \OCA\ProjectCheck\Util\ProjectFormPayload::stage($raw, false);
	}

	/**
	 * API endpoint for deleting project
	 *
	 * @param int $id
	 * @return DataResponse
	 */
	#[NoAdminRequired]
	#[UserRateLimit(limit: 20, period: 60)]
	public function apiDelete(int $id): DataResponse
	{
		$user = $this->userSession->getUser();
		if (!$user) {
			return new DataResponse($this->errorPayload($this->l->t('User not authenticated')), 401);
		}
		if (!$this->projectService->canUserDeleteProject($user->getUID(), $id)) {
			return new DataResponse($this->errorPayload($this->l->t('Access denied')), 403);
		}

		try {
			$this->projectService->deleteProject($id);
			return new DataResponse(['success' => true, 'message' => $this->l->t('Project deleted successfully')]);
		} catch (\Exception $e) {
			return new DataResponse($this->errorPayload($this->l->t('Could not delete project.')), 400);
		}
	}

	/**
	 * Get deletion impact for a project
	 *
	 * @param int $id
	 * @return DataResponse
	 */
	#[NoAdminRequired]
	#[NoCSRFRequired]
	public function getDeletionImpact(int $id): DataResponse
	{
		$user = $this->userSession->getUser();
		if (!$user) {
			return new DataResponse($this->errorPayload($this->l->t('User not authenticated')), 401);
		}
		if (!$this->projectService->canUserDeleteProject($user->getUID(), $id)) {
			return new DataResponse($this->errorPayload($this->l->t('Access denied')), 403);
		}

		try {
			$impact = $this->deletionService->getProjectDeletionImpact($id);
			return new DataResponse(['success' => true, 'impact' => $impact]);
		} catch (\Exception $e) {
			return new DataResponse(['success' => false, 'error' => $this->l->t('Could not load deletion impact.')], 400);
		}
	}

	/**
	 * API endpoint for getting projects by customer
	 *
	 * @param int $customerId
	 * @return DataResponse
	 */
	#[NoAdminRequired]
	#[NoCSRFRequired]
	public function apiByCustomer(int $customerId): DataResponse
	{
		$user = $this->userSession->getUser();
		if (!$user) {
			return new DataResponse($this->errorPayload($this->l->t('User not authenticated')), 401);
		}

		if (!$this->customerService->canUserViewCustomer($user->getUID(), $customerId)) {
			return new DataResponse($this->errorPayload($this->l->t('Access denied')), 403);
		}

		try {
			// Scope projects by customer and per-user visibility.
			$projects = $this->projectService->getUserScopedProjects($user->getUID(), [
				'customer_id' => $customerId,
			]);

			// Convert projects to array format expected by JavaScript
			$projectData = [];
			foreach ($projects as $project) {
				// Get budget information for this project
				$budgetInfo = $this->budgetService->getProjectBudgetInfo($project, $user->getUID());

				$projectData[] = [
					'id' => $project->getId(),
					'name' => $project->getName(),
					'status' => $project->getStatus(),
					'total_budget' => $project->getTotalBudget(),
					'used_budget' => $budgetInfo['used_budget'],
					'remaining_budget' => $budgetInfo['remaining_budget'],
					'consumption_percentage' => $budgetInfo['consumption_percentage'],
					'used_hours' => $budgetInfo['used_hours'],
					'remaining_hours' => $budgetInfo['remaining_hours'],
					'hours_estimated' => $budgetInfo['hours_estimated'],
					'capacity_basis' => $budgetInfo['capacity_basis'],
					'capacity_rate' => $budgetInfo['capacity_rate'],
					'available_hours' => $budgetInfo['available_hours'],
					'warning_level' => $budgetInfo['warning_level'],
					'start_date' => $project->getStartDate() ? $project->getStartDate()->format('d.m.Y') : null,
					'end_date' => $project->getEndDate() ? $project->getEndDate()->format('d.m.Y') : null,
					'priority' => $project->getPriority(),
					'hourly_rate' => $project->getHourlyRate(),
					'available_hours' => $project->getAvailableHours()
				];
			}

			return new DataResponse([
				'success' => true,
				'projects' => $projectData,
			]);
		} catch (\Exception $e) {
			return new DataResponse($this->errorPayload($this->l->t('Could not load customer projects.')), 400);
		}
	}

	private function toSafeProjectErrorMessage(\Exception $e, string $fallback): string
	{
		$message = trim($e->getMessage());
		if ($message === '') {
			return $fallback;
		}

		// Never echo raw exception text by broad regex — DB / PDO / MariaDB errors
		// often start with "Cannot …" or contain "must be …" and would leak schema.
		$localized = match ($message) {
			'Hourly rate is required when the project has a budget in project-rate mode' => $this->l->t('Hourly rate is required when the project has a budget and uses one rate for the whole project.'),
			'Budget too low for the specified hourly rate' => $this->l->t('Budget too low for the specified hourly rate.'),
			'End date must be on or after the start date' => $this->l->t('End date must be on or after the start date.'),
			'Invalid start or end date' => $this->l->t('Invalid start or end date.'),
			'The pricing method cannot be changed after time has been logged on this project.' => $this->l->t('The pricing method is locked because time has already been logged on this project.'),
			'Customer not found' => $this->l->t('Customer not found'),
			'Customer is required' => $this->l->t('Customer is required'),
			'Access denied' => $this->l->t('Access denied'),
			'Project not found' => $this->l->t('Project not found'),
			'User not authenticated' => $this->l->t('User not authenticated'),
			'Invalid status value' => $this->l->t('Invalid status value'),
			'Invalid priority value' => $this->l->t('Invalid priority value'),
			'Invalid project type value' => $this->l->t('Invalid project type value'),
			'Invalid parameters' => $this->l->t('Invalid parameters'),
			'Hourly rate must be a non-negative number' => $this->l->t('Hourly rate must be a non-negative number'),
			'Total budget must be a non-negative number' => $this->l->t('Total budget must be a non-negative number'),
			'Available hours must be a non-negative number' => $this->l->t('Available hours must be a non-negative number'),
			'Project name must be 100 characters or less' => $this->l->t('Project name must be 100 characters or less'),
			'Short description must be 500 characters or less' => $this->l->t('Short description must be 500 characters or less'),
			'Detailed description must be 2000 characters or less' => $this->l->t('Detailed description must be 2000 characters or less'),
			'New projects cannot be created as archived. Create an active project and use “Archive” from the project view.' => $this->l->t('New projects cannot be created as archived. Create an active project and use “Archive” from the project view.'),
			'Cannot edit completed, cancelled, or archived projects. To work on an archived project again, reactivate it from the project page.' => $this->l->t('Cannot edit completed, cancelled, or archived projects. To work on an archived project again, reactivate it from the project page.'),
			'Project was modified by someone else. Reload the form and try again.' => $this->l->t('Project was modified by someone else. Reload the form and try again.'),
			'Create already in progress. Please wait and refresh.' => $this->l->t('Create already in progress. Please wait and refresh.'),
			default => null,
		};
		if ($localized !== null) {
			return $this->clipUserFacingError($localized);
		}

		if (preg_match("/^Invalid status transition from '(.+)' to '(.+)'$/", $message, $m) === 1) {
			return $this->clipUserFacingError($this->l->t(
				'Cannot change status from %1$s to %2$s. Choose an allowed status, or use “Change status” on the project page.',
				[$m[1], $m[2]]
			));
		}

		if (preg_match("/^Field '([a-z_]+)' is required$/", $message, $m) === 1) {
			// Only known validation keys — never echo arbitrary snake_case internals.
			$label = match ($m[1]) {
				'name' => $this->l->t('Project name'),
				'short_description' => $this->l->t('Short description'),
				'customer_id' => $this->l->t('Customer'),
				default => null,
			};
			if ($label === null) {
				return $fallback;
			}
			return $this->clipUserFacingError($this->l->t('%s is required', [$label]));
		}

		return $fallback;
	}

	/**
	 * Cap redirect/query-reflected messages (phishing / log noise / oversized GET).
	 */
	private function clipUserFacingError(string $message, int $maxLen = 280): string
	{
		$message = trim(preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $message) ?? $message);
		if (function_exists('mb_strlen') && function_exists('mb_substr')) {
			if (mb_strlen($message) > $maxLen) {
				return mb_substr($message, 0, $maxLen - 1) . '…';
			}
			return $message;
		}
		if (strlen($message) > $maxLen) {
			return substr($message, 0, $maxLen - 1) . '…';
		}
		return $message;
	}

	private function pricingModeLabel(string $mode): string
	{
		return match (CostRateMode::normalize($mode)) {
			CostRateMode::EMPLOYEE => $this->l->t('Rate per employee (master data)'),
			CostRateMode::PROJECT_MEMBER => $this->l->t('Rate per person on this project'),
			default => $this->l->t('One rate for the whole project'),
		};
	}

	/**
	 * @return array{success: false, error: string, message: string}
	 */
	private function errorPayload(string $message): array
	{
		return [
			'success' => false,
			'error' => $message,
			'message' => $message,
		];
	}

	/**
	 * Canonical fingerprint of the create payload for idempotency replay
	 * detection. The nonce/key itself and the CSRF token are excluded — they
	 * identify the submission, they are not part of the semantic payload.
	 *
	 * @param array<string, mixed> $data
	 */
	private function createPayloadFingerprint(array $data): string
	{
		$canonical = $data;
		unset(
			$canonical['requesttoken'],
			$canonical['pc_form_nonce'],
			$canonical['idempotencyKey'],
			$canonical['Idempotency-Key']
		);
		ksort($canonical);
		return hash('sha256', (string) json_encode($canonical, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
	}

}
