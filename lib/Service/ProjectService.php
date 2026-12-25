<?php

declare(strict_types=1);

/**
 * ProjectService for the projectcheck app
 *
 * @copyright Copyright (c) 2024, Nextcloud GmbH
 * @license AGPL-3.0-or-later
 */

namespace OCA\ProjectCheck\Service;

use OCA\ProjectCheck\Db\Project;
use OCA\ProjectCheck\Db\ProjectMember;
use OCA\ProjectCheck\Db\ProjectMapper;
use OCA\ProjectCheck\Db\ProjectQueryColumns;
use OCA\ProjectCheck\Util\CostRateMode;
use OCA\ProjectCheck\Util\FormDecimal;
use OCA\ProjectCheck\Util\ProjectCalculator;
use OCA\ProjectCheck\Util\ProjectCapacity;
use OCA\ProjectCheck\Util\ProjectFormPayload;
use OCA\ProjectCheck\Util\ProjectMemberRole;
use OCA\ProjectCheck\Util\SafeDateTime;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use OCP\IUserSession;
use OCP\IUserManager;
use OCP\IConfig;
use OCP\IGroupManager;

/**
 * Class ProjectService
 *
 * @package OCA\ProjectControl\Service
 */
class ProjectService
{
	/** @var list<string> All stored project status values */
	public const PROJECT_STATUSES = ['Active', 'On Hold', 'Completed', 'Cancelled', 'Archived'];
	public const DEFAULT_MEMBER_ROLE = ProjectMemberRole::MEMBER;

	/** @var IDBConnection */
	private $db;

	/** @var IUserSession */
	private $userSession;



	/** @var ProjectCalculator */
	private $calculator;

	/** @var IUserManager */
	private $userManager;

	/** @var IConfig */
	private $config;

	/** @var IGroupManager */
	private $groupManager;

	/** @var ProjectMapper|null */
	private $projectMapper;

	/** @var BudgetService|null */
	private $budgetService;

	/** @var AccessControlService|null */
	private $accessControl;

	/** @var ProjectMemberHourlyRateService|null */
	private $projectMemberHourlyRateService;

	/**
	 * ProjectService constructor
	 *
	 * @param IDBConnection $db
	 * @param IUserSession $userSession
	 * @param IUserManager $userManager
	 * @param IConfig $config
	 * @param IGroupManager $groupManager
	 * @param ProjectMapper|null $projectMapper
	 * @param BudgetService|null $budgetService
	 * @param AccessControlService|null $accessControl
	 * @param ProjectMemberHourlyRateService|null $projectMemberHourlyRateService
	 */
	public function __construct(IDBConnection $db, IUserSession $userSession, IUserManager $userManager, IConfig $config, IGroupManager $groupManager, ?ProjectMapper $projectMapper = null, ?BudgetService $budgetService = null, ?AccessControlService $accessControl = null, ?ProjectMemberHourlyRateService $projectMemberHourlyRateService = null)
	{
		$this->db = $db;
		$this->userSession = $userSession;
		$this->userManager = $userManager;
		$this->config = $config;
		$this->groupManager = $groupManager;
		$this->projectMapper = $projectMapper ?? new ProjectMapper($db);
		$this->budgetService = $budgetService;
		$this->accessControl = $accessControl;
		$this->projectMemberHourlyRateService = $projectMemberHourlyRateService;
		$this->calculator = new ProjectCalculator();
	}

	public function setProjectMemberHourlyRateService(?ProjectMemberHourlyRateService $service): void
	{
		$this->projectMemberHourlyRateService = $service;
	}

	/**
	 * True when the project has at least one time entry (locks cost_rate_mode).
	 */
	public function projectHasLoggedTime(int $projectId): bool
	{
		$qb = $this->db->getQueryBuilder();
		$qb->select($qb->createFunction('COUNT(*)'))
			->from('pc_time_entries')
			->where($qb->expr()->eq('project_id', $qb->createNamedParameter($projectId, IQueryBuilder::PARAM_INT)));
		$count = $qb->executeQuery()->fetchOne();
		return (int) $count > 0;
	}

	public function isActiveTeamMember(int $projectId, string $userId): bool
	{
		return $this->getProjectMemberActive($projectId, $userId) !== null;
	}

	/**
	 * Whether a system or app administrator may add their own time entries to a project even
	 * though they are not on the project team.
	 *
	 * Allowed for {@see CostRateMode::PROJECT} (fixed project rate) and {@see CostRateMode::EMPLOYEE}
	 * (organisation-wide employee master rate). Not allowed for
	 * {@see CostRateMode::PROJECT_MEMBER} pricing because the per-member rate would not exist
	 * for the non-member admin — there is no rate to charge against.
	 *
	 * This is the *capability* check (mode + admin status). It does NOT check whether the
	 * project is currently accepting new time entries; combine with {@see Project::allowsTimeTracking()}.
	 */
	public function isAdminTimeEntryOverrideEligible(string $userId, string $costRateMode): bool
	{
		$mode = CostRateMode::normalize($costRateMode);
		if ($mode === CostRateMode::PROJECT_MEMBER) {
			return false;
		}
		return $this->hasGlobalProjectAccess($userId);
	}

	/**
	 * Whether the user may *log* time on a specific project (server-authoritative).
	 *
	 * Composes the three independent rules into a single check used by controllers,
	 * pickers and templates so they all agree:
	 *  - the project must currently accept time entries (Active / On Hold),
	 *  - the user must be allowed to see the project at all, and
	 *  - the user must either be on the team or qualify for the admin override.
	 */
	public function canUserAddTimeEntryForProject(string $userId, int $projectId): bool
	{
		$project = $this->getProject($projectId);
		if ($project === null) {
			return false;
		}
		if (!$project->allowsTimeTracking()) {
			return false;
		}
		if (!$this->canUserAccessProject($userId, $projectId)) {
			return false;
		}
		if ($this->isActiveTeamMember($projectId, $userId)) {
			return true;
		}
		return $this->isAdminTimeEntryOverrideEligible($userId, (string) $project->getCostRateMode());
	}

	/**
	 * Convenience: would this user be using the *admin override* if they logged time on
	 * the given project right now (i.e. they qualify for the override and are not on
	 * the team)? Used by the UI to surface a clear "you are logging as administrator"
	 * notice and badge.
	 */
	public function isUsingAdminTimeEntryOverride(string $userId, int $projectId): bool
	{
		$project = $this->getProject($projectId);
		if ($project === null) {
			return false;
		}
		if ($this->isActiveTeamMember($projectId, $userId)) {
			return false;
		}
		return $this->isAdminTimeEntryOverrideEligible($userId, (string) $project->getCostRateMode());
	}

	public function getActiveProjectMember(int $projectId, string $userId): ?ProjectMember
	{
		return $this->getProjectMemberActive($projectId, $userId);
	}

	/**
	 * null = all projects (system or app org admin / NC group admin)
	 * otherwise: project IDs the user may use for scoped stats
	 *
	 * @return list<int>|null
	 */
	public function getAccessibleProjectIdListForUser(string $userId): ?array
	{
		if ($this->hasGlobalProjectAccess($userId)) {
			return null;
		}
		$ids = [];
		$qb = $this->db->getQueryBuilder();
		$qb->select('p.id')
			->from('pc_projects', 'p')
			->where($qb->expr()->eq('p.created_by', $qb->createNamedParameter($userId)));
		$rs = $qb->executeQuery();
		while ($r = $rs->fetch()) {
			$ids[] = (int) $r['id'];
		}
		$rs->closeCursor();
		$qb = $this->db->getQueryBuilder();
		$qb->select('p2.id')
			->from('pc_project_members', 'm')
			->innerJoin('m', 'pc_projects', 'p2', $qb->expr()->eq('m.project_id', 'p2.id'))
			->where($qb->expr()->eq('m.user_id', $qb->createNamedParameter($userId)))
			->andWhere($this->buildActiveMemberExpression($qb, 'm'));
		$rs = $qb->executeQuery();
		while ($r = $rs->fetch()) {
			$ids[] = (int) $r['id'];
		}
		$rs->closeCursor();
		$ids = array_values(array_unique($ids));
		return $ids;
	}

	/**
	 * @param list<int> $ids
	 * @return list<Project>
	 */
	public function getProjectsByIdList(array $ids): array
	{
		if ($ids === []) {
			return [];
		}
		$out = [];
		foreach ($ids as $id) {
			$p = $this->getProject((int) $id);
			if ($p !== null) {
				$out[] = $p;
			}
		}
		return $out;
	}

	/**
	 * getProjects() result restricted to the projects this user may log time on.
	 *
	 * Used to populate the time-entry form's project picker. Tighter than plain
	 * "can access" because:
	 *   - the project must currently accept time entries (Active / On Hold), and
	 *   - non-member admins are only allowed for project- or employee-rate projects
	 *     (per-member pricing has no rate they could be charged at).
	 *
	 * Historical (archived/completed) projects are intentionally excluded here.
	 * Callers that explicitly need archived results for the *filter* dropdown
	 * (e.g. read-only history filters) keep using {@see canUserAccessProject}
	 * via the dedicated paths in {@see TimeEntryController}.
	 *
	 * @param array<string, mixed> $filters
	 * @return list<Project>
	 */
	public function getProjectsForUserTimeEntry(string $userId, array $filters = []): array
	{
		$all = $this->getProjects($filters);
		$out = [];
		foreach ($all as $p) {
			$pid = (int) $p->getId();
			if (!$p->allowsTimeTracking()) {
				// Keep historical projects available to the *list filter* dropdown
				// (which passes statuses including Archived/Completed) so users can
				// review old entries. They are filtered out for the *create* form
				// at the controller level via the status whitelist.
				if ($this->canUserAccessProject($userId, $pid)) {
					$out[] = $p;
				}
				continue;
			}
			if ($this->canUserAddTimeEntryForProject($userId, $pid)) {
				$out[] = $p;
			}
		}
		return $out;
	}

	/**
	 * Create a new project
	 *
	 * @param array $data
	 * @return Project
	 * @throws \Exception
	 */
	public function createProject(array $data, ?string $actorUserId = null): Project
	{
		if ($actorUserId !== null) {
			$user = $this->userManager->get($actorUserId);
			if (!$user || !$user->isEnabled()) {
				throw new \Exception('User not authenticated');
			}
		} else {
			$user = $this->userSession->getUser();
			if (!$user) {
				throw new \Exception('User not authenticated');
			}
		}
		$userId = $user->getUID();
		if (!$this->canUserCreateProject($userId)) {
			throw new \Exception('Access denied');
		}

		try {
			$data = ProjectFormPayload::stage($data, true);
		} catch (\InvalidArgumentException $e) {
			throw new \Exception($e->getMessage());
		}

		$this->validateProjectData($data);

		// Get user's default settings
		$defaultHourlyRate = $this->config->getUserValue(
			$userId,
			'projectcheck',
			'default_hourly_rate',
			$this->config->getAppValue('projectcheck', 'default_hourly_rate', '50.00')
		);
		$defaultStatus = $this->config->getUserValue(
			$userId,
			'projectcheck',
			'default_project_status',
			$this->config->getAppValue('projectcheck', 'default_project_status', 'Active')
		);
		$defaultPriority = $this->config->getUserValue(
			$userId,
			'projectcheck',
			'default_project_priority',
			$this->config->getAppValue('projectcheck', 'default_project_priority', 'Medium')
		);

		$requestedStatus = $data['status'] ?? $defaultStatus;
		if ($requestedStatus === 'Archived') {
			throw new \Exception('New projects cannot be created as archived. Create an active project and use “Archive” from the project view.');
		}

		$costRateMode = CostRateMode::normalize($data['cost_rate_mode'] ?? null);
		try {
			$totalBudget = array_key_exists('total_budget', $data)
				? FormDecimal::coerce($data['total_budget'])
				: 0.0;
			$submittedRate = array_key_exists('hourly_rate', $data)
				? FormDecimal::coerce($data['hourly_rate'])
				: null;
		} catch (\InvalidArgumentException $e) {
			throw new \Exception('Hourly rate must be a non-negative number');
		}

		$hourlyRate = 0.0;
		if ($costRateMode === CostRateMode::PROJECT) {
			$hourlyRate = ($submittedRate !== null && $submittedRate > 0)
				? $submittedRate
				: (float) $defaultHourlyRate;
		} elseif ($submittedRate !== null) {
			$hourlyRate = $submittedRate;
		}

		$availableHours = ProjectCapacity::storedAvailableHours($totalBudget, $hourlyRate, $costRateMode);

		$project = new Project();
		$project->setName($data['name']);
		$project->setShortDescription($data['short_description']);
		$project->setDetailedDescription($data['detailed_description'] ?? '');
		$project->setCustomerId($data['customer_id']);
		$project->setHourlyRate($hourlyRate);
		$project->setTotalBudget($totalBudget);
		$project->setAvailableHours($availableHours);
		$project->setCategory($data['category'] ?? '');
		$project->setPriority($data['priority'] ?? $defaultPriority);
		$project->setStatus($requestedStatus);
		$project->setStartDate($this->parseEuropeanDate($data['start_date'] ?? null));
		$project->setEndDate($this->parseEuropeanDate($data['end_date'] ?? null));
		$project->setTags($data['tags'] ?? '');
		$project->setProjectType($data['project_type'] ?? 'client');
		$project->setCostRateMode($costRateMode);
		$project->setCreatedBy($user->getUID());
		$project->setCreatedAt(new \DateTime());
		$project->setUpdatedAt(new \DateTime());

		$qb = $this->db->getQueryBuilder();
		$values = [
			'name' => $qb->createNamedParameter($project->getName()),
			'short_description' => $qb->createNamedParameter($project->getShortDescription()),
			'detailed_description' => $qb->createNamedParameter($project->getDetailedDescription()),
			'customer_id' => $qb->createNamedParameter($project->getCustomerId(), IQueryBuilder::PARAM_INT),
			'hourly_rate' => $qb->createNamedParameter($project->getHourlyRate()),
			'total_budget' => $qb->createNamedParameter($project->getTotalBudget()),
			'available_hours' => $qb->createNamedParameter($project->getAvailableHours()),
			'category' => $qb->createNamedParameter($project->getCategory()),
			'priority' => $qb->createNamedParameter($project->getPriority()),
			'status' => $qb->createNamedParameter($project->getStatus()),
			'start_date' => $project->getStartDate() ? $qb->createNamedParameter($project->getStartDate()->format('Y-m-d H:i:s')) : $qb->createNamedParameter(null, IQueryBuilder::PARAM_NULL),
			'end_date' => $project->getEndDate() ? $qb->createNamedParameter($project->getEndDate()->format('Y-m-d H:i:s')) : $qb->createNamedParameter(null, IQueryBuilder::PARAM_NULL),
			'tags' => $qb->createNamedParameter($project->getTags()),
			'created_by' => $qb->createNamedParameter($project->getCreatedBy()),
			'created_at' => $qb->createNamedParameter($project->getCreatedAt()->format('Y-m-d H:i:s')),
			'updated_at' => $qb->createNamedParameter($project->getUpdatedAt()->format('Y-m-d H:i:s')),
			'project_type' => $qb->createNamedParameter($project->getProjectType()),
			'cost_rate_mode' => $qb->createNamedParameter($project->getCostRateMode()),
		];

		$qb->insert('pc_projects')->values($values);
		$qb->executeStatement();
		$project->setId($this->db->lastInsertId('pc_projects'));

		// Ensure the creator is also stored as an active project member so that
		// membership-based queries (team lists, scoped stats, etc.) treat them as
		// part of the project, not just as the creator record.
		try {
			// Use the public API so all invariants (editable state, account checks)
			// are applied consistently. Swallow failures so a project can still be
			// created even if the membership insert hits a legacy edge case.
			// The creator is a project Manager (settlement rights) by default
			// (feature spec D5a); the created_by check remains a fallback.
			$this->addTeamMember((int) $project->getId(), $userId, ProjectMemberRole::MANAGER, null, $actorUserId);
		} catch (\Throwable $e) {
			// Intentionally ignore; access control still treats the creator as
			// having project access via created_by even if the membership row is
			// missing.
		}

		return $project;
	}

	/**
	 * Get project by ID
	 *
	 * @param int $id
	 * @return Project|null
	 */
	public function getProject(int $id): ?Project
	{
		$qb = $this->db->getQueryBuilder();
		$qb->select(...ProjectQueryColumns::withExtra('p', 'c.name as customer_name'))
			->from('pc_projects', 'p')
			->leftJoin('p', 'pc_customers', 'c', $qb->expr()->eq('p.customer_id', 'c.id'))
			->where($qb->expr()->eq('p.id', $qb->createNamedParameter($id, IQueryBuilder::PARAM_INT)));

		$result = $qb->executeQuery();
		$row = $result->fetch();
		$result->closeCursor();

		if (!$row) {
			return null;
		}

		return $this->mapRowToProject($row);
	}

	/**
	 * Get filtered list of projects
	 *
	 * @param array $filters
	 * @return array
	 */
	public function getProjects(array $filters = []): array
	{
		$qb = $this->db->getQueryBuilder();
		$qb->select(...ProjectQueryColumns::withExtra('p', 'c.name as customer_name'))
			->from('pc_projects', 'p')
			->leftJoin('p', 'pc_customers', 'c', $qb->expr()->eq('p.customer_id', 'c.id'));

		// Apply filters
		if (isset($filters['status']) && $filters['status'] === 'all') {
			// Explicit "all" means no status filter
			$filters['status'] = '';
		}

		if (!empty($filters['status'])) {
			if (is_array($filters['status'])) {
				// Handle multiple statuses
				$statusParams = [];
				foreach ($filters['status'] as $status) {
					$statusParams[] = $qb->createNamedParameter($status);
				}
				$qb->andWhere($qb->expr()->in('p.status', $statusParams));
			} else {
				// Handle single status
				$qb->andWhere($qb->expr()->eq('p.status', $qb->createNamedParameter($filters['status'])));
			}
		}

		if (!empty($filters['customer_id'])) {
			$qb->andWhere($qb->expr()->eq('p.customer_id', $qb->createNamedParameter($filters['customer_id'], IQueryBuilder::PARAM_INT)));
		}


		if (!empty($filters['priority'])) {
			$qb->andWhere($qb->expr()->eq('p.priority', $qb->createNamedParameter($filters['priority'])));
		}

		if (!empty($filters['project_type'])) {
			$qb->andWhere($qb->expr()->eq('p.project_type', $qb->createNamedParameter($filters['project_type'])));
		}

		// Settlement posture filter — pure counter predicates (spec §13).
		if (!empty($filters['settlement'])) {
			\OCA\ProjectCheck\Db\ProjectSettlementFilter::apply($qb, (string)$filters['settlement'], 'p');
		}

		// Optional hard project-id scope (used for per-user visibility scoping).
		if (array_key_exists('id_in', $filters) && is_array($filters['id_in'])) {
			if ($filters['id_in'] === []) {
				// Explicitly empty scope: no projects are visible.
				$qb->andWhere('1 = 0');
			} else {
				$qb->andWhere(
					$qb->expr()->in('p.id', $qb->createNamedParameter($filters['id_in'], IQueryBuilder::PARAM_INT_ARRAY))
				);
			}
		}

		if (!empty($filters['search'])) {
			$search = '%' . $filters['search'] . '%';
			$qb->andWhere($qb->expr()->orX(
				$qb->expr()->like('p.name', $qb->createNamedParameter($search)),
				$qb->expr()->like('p.short_description', $qb->createNamedParameter($search)),
				$qb->expr()->like('c.name', $qb->createNamedParameter($search)),
			));
		}

		// Apply pagination
		if (isset($filters['limit'])) {
			$qb->setMaxResults($filters['limit']);
		}

		if (isset($filters['offset'])) {
			$qb->setFirstResult($filters['offset']);
		}

		// Apply sorting (allowlisted for security - no SQL injection)
		$sortColumnMap = [
			'name' => 'p.name',
			'customer_name' => 'c.name',
			'project_type' => 'p.project_type',
			'status' => 'p.status',
			'created_at' => 'p.created_at',
		];
		$requestedSort = $filters['sort'] ?? 'created_at';
		$sortField = $sortColumnMap[$requestedSort] ?? 'p.created_at';
		$requestedDirection = strtoupper((string)($filters['direction'] ?? 'DESC'));
		$sortDirection = ($requestedDirection === 'ASC') ? 'ASC' : 'DESC';
		$qb->orderBy($sortField, $sortDirection);

		$result = $qb->executeQuery();
		$projects = [];

		while ($row = $result->fetch()) {
			$projects[] = $this->mapRowToProject($row);
		}

		$result->closeCursor();

		return $projects;
	}

	/**
	 * Get projects for list view: filtered, enriched with budget info, and sorted.
	 * Handles both DB-sortable columns and computed columns (remaining_budget, progress).
	 *
	 * @param array $filters search, status, priority, project_type, customer_id, limit, offset
	 * @param string $sort User-facing: name, customer, type, status, remaining_budget, progress
	 * @param string $direction asc|desc
	 * @param string $userId
	 * @return array<int, array{project: Project, budgetInfo: array}>
	 */
	public function getProjectsForListView(array $filters, string $sort, string $direction, string $userId): array
	{
		if ($this->budgetService === null) {
			throw new \RuntimeException('BudgetService is required for getProjectsForListView');
		}

		$sortToDbColumn = [
			'name' => 'name',
			'customer' => 'customer_name',
			'type' => 'project_type',
			'status' => 'status',
		];
		$dbSortable = isset($sortToDbColumn[$sort]);
		$dbSort = $dbSortable ? $sortToDbColumn[$sort] : 'created_at';
		$dbDirection = ($direction === 'desc') ? 'DESC' : 'ASC';

		$dbFilters = array_merge($filters, [
			'sort' => $dbSort,
			'direction' => $dbDirection,
		]);

		// Restrict the project set to what the user may actually access, unless
		// they have global project access (system admin or app org admin).
		$accessibleIds = $this->getAccessibleProjectIdListForUser($userId);
		if ($accessibleIds !== null) {
			$dbFilters['id_in'] = $accessibleIds;
		}

		// For computed columns, use created_at as placeholder for initial DB sort
		if ($sort === 'remaining_budget' || $sort === 'progress') {
			$dbFilters['sort'] = 'created_at';
			$dbFilters['direction'] = 'DESC';
		}

		$projects = $this->getProjects($dbFilters);
		$enriched = $this->enrichProjectsWithBudgetInfo($projects, $userId);

		// For computed columns, sort in PHP after enrichment
		if ($sort === 'remaining_budget' || $sort === 'progress') {
			$computeRemaining = static function (array $item): float {
				if (isset($item['budgetInfo']['remaining_budget'])) {
					return (float)$item['budgetInfo']['remaining_budget'];
				}
				if (isset($item['project']) && method_exists($item['project'], 'getTotalBudget')) {
					$total = $item['project']->getTotalBudget();
					return $total !== null ? (float)$total : PHP_FLOAT_MAX;
				}
				return PHP_FLOAT_MAX;
			};
			$computeProgress = static function (array $item): float {
				return isset($item['budgetInfo']['consumption_percentage'])
					? (float)$item['budgetInfo']['consumption_percentage']
					: 0.0;
			};
			usort($enriched, static function (array $a, array $b) use ($sort, $direction, $computeRemaining, $computeProgress): int {
				$valA = $sort === 'remaining_budget' ? $computeRemaining($a) : $computeProgress($a);
				$valB = $sort === 'remaining_budget' ? $computeRemaining($b) : $computeProgress($b);
				if ($valA === $valB) {
					return 0;
				}
				$cmp = $valA < $valB ? -1 : 1;
				return $direction === 'desc' ? -$cmp : $cmp;
			});
		}

		return $enriched;
	}

	/**
	 * Enrich projects with budget information.
	 *
	 * @param array<Project> $projects
	 * @param string $userId
	 * @return array<int, array{project: Project, budgetInfo: array}>
	 */
	public function enrichProjectsWithBudgetInfo(array $projects, string $userId): array
	{
		if ($this->budgetService === null) {
			throw new \RuntimeException('BudgetService is required for enrichProjectsWithBudgetInfo');
		}

		$enriched = [];
		foreach ($projects as $project) {
			try {
				$budgetInfo = $this->budgetService->getProjectBudgetInfo($project, $userId);
				$enriched[] = [
					'project' => $project,
					'budgetInfo' => $budgetInfo,
					'canEdit' => $this->canUserEditProject($userId, $project->getId()),
				];
			} catch (\Exception $e) {
				$capacity = ProjectCapacity::forProject($project, 0.0);
				$enriched[] = [
					'project' => $project,
					'budgetInfo' => [
						'total_budget' => $project->getTotalBudget() ?? 0,
						'used_budget' => 0,
						'remaining_budget' => $project->getTotalBudget() ?? 0,
						'consumption_percentage' => 0,
						'warning_level' => 'none',
						'used_hours' => 0,
						'remaining_hours' => $capacity['remaining_hours'],
						'available_hours' => $capacity['available_hours'],
						'hours_estimated' => $capacity['hours_estimated'],
						'capacity_basis' => $capacity['basis'],
						'capacity_rate' => $capacity['rate'],
					],
					'canEdit' => $this->canUserEditProject($userId, $project->getId()),
				];
			}
		}
		return $enriched;
	}

	/**
	 * Count projects with filters (status, customer, priority, project_type, search)
	 *
	 * @param array $filters
	 * @return int
	 */
	public function countProjects(array $filters = []): int
	{
		$countFilters = $filters;
		unset($countFilters['limit'], $countFilters['offset'], $countFilters['sort'], $countFilters['direction']);
		// Fallback if mapper was not injected (legacy DI)
		if (!$this->projectMapper) {
			$this->projectMapper = new \OCA\ProjectCheck\Db\ProjectMapper($this->db);
		}

		return $this->projectMapper->countWithFilters($countFilters);
	}

	/**
	 * Count projects visible to a specific user (creator, member, or global admin/app-admin).
	 *
	 * @param array $filters
	 */
	public function countProjectsForUser(array $filters, string $userId): int
	{
		$countFilters = $filters;
		unset($countFilters['limit'], $countFilters['offset'], $countFilters['sort'], $countFilters['direction']);

		$ids = $this->getAccessibleProjectIdListForUser($userId);
		if ($ids !== null) {
			$countFilters['id_in'] = $ids;
		}

		if (!$this->projectMapper) {
			$this->projectMapper = new \OCA\ProjectCheck\Db\ProjectMapper($this->db);
		}

		return $this->projectMapper->countWithFilters($countFilters);
	}

	/**
	 * Update existing project
	 *
	 * @param int $id
	 * @param array $data
	 * @return Project
	 * @throws \Exception
	 */
	public function updateProject(int $id, array $data): Project
	{
		$project = $this->getProject($id);
		if (!$project) {
			throw new \Exception('Project not found');
		}

		if ($project->isCompleted() || $project->isCancelled() || $project->isArchived()) {
			throw new \Exception('Cannot edit completed, cancelled, or archived projects. To work on an archived project again, reactivate it from the project page.');
		}

		// Defense in depth: controllers already check, but every write path must.
		$user = $this->userSession->getUser();
		if (!$user) {
			throw new \Exception('User not authenticated');
		}
		if (!$this->canUserEditProject($user->getUID(), $id)) {
			throw new \Exception('Access denied');
		}

		$previousStatus = $project->getStatus();
		$existingBudget = (float) $project->getTotalBudget();
		$existingRate = (float) $project->getHourlyRate();
		$existingMode = CostRateMode::normalize($project->getCostRateMode());

		// Stage allowlisted fields + coerce decimals BEFORE merge so "" never
		// overwrites a stored DECIMAL (full HTML forms always POST empties).
		try {
			$staged = ProjectFormPayload::stage($data);
		} catch (\InvalidArgumentException $e) {
			throw new \Exception($e->getMessage());
		}
		$pricingTouchedInRequest = $this->pricingFieldsDifferFromStored(
			$staged,
			$existingBudget,
			$existingRate,
			$existingMode
		);

		// Merge incoming data with existing project to allow partial updates (e.g. status-only or rate-only changes)
		$data = $this->mergeWithExistingProjectData($project, $staged);

		$this->validateProjectData($data, $id, $pricingTouchedInRequest);

		if (isset($data['status']) && (string)$data['status'] !== (string)$previousStatus) {
			$this->assertStatusTransitionAllowed((string)$previousStatus, (string)$data['status']);
		}

		if (isset($data['cost_rate_mode'])) {
			$newMode = CostRateMode::normalize($data['cost_rate_mode']);
			$currentMode = $project->getCostRateMode();
			if ($newMode !== $currentMode) {
				if ($this->projectHasLoggedTime($id)) {
					throw new \Exception('The pricing method cannot be changed after time has been logged on this project.');
				}
				$data['cost_rate_mode'] = $newMode;
			}
		}

		$modeForCapacity = CostRateMode::normalize($data['cost_rate_mode'] ?? $project->getCostRateMode());
		// Always recompute capacity from the merged budget/rate so we never
		// persist a stale "" / non-numeric available_hours from the form.
		try {
			$budget = FormDecimal::coerce($data['total_budget'] ?? 0);
			$rate = FormDecimal::coerce($data['hourly_rate'] ?? 0);
		} catch (\InvalidArgumentException $e) {
			throw new \Exception('Hourly rate must be a non-negative number');
		}
		if ($budget > 0 && $rate > 0) {
			$data['available_hours'] = ProjectCapacity::storedAvailableHours($budget, $rate, $modeForCapacity);
		} else {
			// Zero budget or missing rate → store 0, never "".
			$data['available_hours'] = 0.0;
		}

		$expectedUpdatedAt = $project->getUpdatedAt();
		$expectedStamp = $expectedUpdatedAt instanceof \DateTimeInterface
			? $expectedUpdatedAt->format('Y-m-d H:i:s')
			: null;
		if ($expectedStamp === null) {
			// Optimistic locking is mandatory: never run an unguarded
			// last-write-wins UPDATE (pc_projects.updated_at is NOT NULL, so a
			// missing stamp means a broken hydration path — refuse the write).
			throw new \RuntimeException('Cannot update project without a concurrency stamp');
		}

		$qb = $this->db->getQueryBuilder();
		$qb->update('pc_projects')
			->set('updated_at', $qb->createNamedParameter((new \DateTime())->format('Y-m-d H:i:s')));

		// Map form field names to database column names
		$dbFieldMapping = [
			'name' => 'name',
			'short_description' => 'short_description',
			'detailed_description' => 'detailed_description',
			'customer_id' => 'customer_id',
			'hourly_rate' => 'hourly_rate',
			'total_budget' => 'total_budget',
			'available_hours' => 'available_hours',
			'category' => 'category',
			'start_date' => 'start_date',
			'end_date' => 'end_date',
			'status' => 'status',
			'priority' => 'priority',
			'tags' => 'tags',
			'project_type' => 'project_type',
			'cost_rate_mode' => 'cost_rate_mode',
		];

		foreach ($data as $field => $value) {
			// Only process fields that exist in our mapping
			if (isset($dbFieldMapping[$field])) {
				$dbField = $dbFieldMapping[$field];

				// Handle date fields
				if (in_array($field, ['start_date', 'end_date'])) {
					if (!empty($value)) {
						$dateObj = $this->parseEuropeanDate($value);
						$value = $dateObj ? $dateObj->format('Y-m-d H:i:s') : null;
					} else {
						$value = null; // Set to NULL if empty
					}
				}

				// Handle numeric fields
				if (in_array($field, ['customer_id']) && !empty($value)) {
					$value = (int)$value;
				}

				// DECIMAL columns reject HTML empty strings (SQLSTATE 22007).
				if (in_array($field, ['hourly_rate', 'total_budget', 'available_hours'], true)) {
					try {
						$value = FormDecimal::coerce($value);
					} catch (\InvalidArgumentException $e) {
						throw new \Exception(ucfirst(str_replace('_', ' ', $field)) . ' must be a non-negative number');
					}
				}

				if ($value === null) {
					$qb->set($dbField, $qb->createNamedParameter(null, IQueryBuilder::PARAM_NULL));
				} else {
					$qb->set($dbField, $qb->createNamedParameter($value));
				}
			}
		}

		$qb->where($qb->expr()->eq('id', $qb->createNamedParameter($id, IQueryBuilder::PARAM_INT)));
		// Optimistic concurrency: concurrent editors / settlement touches lose safely.
		$qb->andWhere($qb->expr()->eq('updated_at', $qb->createNamedParameter($expectedStamp)));

		$affected = $qb->executeStatement();
		if ($affected === 0) {
			throw new \Exception('Project was modified by someone else. Reload the form and try again.');
		}

		return $this->getProject($id);
	}

	/**
	 * Delete/cancel project
	 *
	 * @param int $id
	 * @return bool
	 * @throws \Exception
	 */
	/**
	 * Maintenance only: update projects.updated_at (does not run user-edit or workflow rules).
	 * Used by cron/CLI; never expose as a user-facing HTTP action.
	 */
	public function touchProjectRowTimestampForMaintenance(int $id): void
	{
		$qb = $this->db->getQueryBuilder();
		$qb->update('pc_projects')
			->set('updated_at', $qb->createNamedParameter((new \DateTime())->format('Y-m-d H:i:s')))
			->where($qb->expr()->eq('id', $qb->createNamedParameter($id, IQueryBuilder::PARAM_INT)));
		$qb->executeStatement();
	}

	/**
	 * System event: force project to Cancelled (e.g. when owner account is removed).
	 * Bypasses normal status transitions. Does not apply to already Completed/Cancelled.
	 */
	public function cancelProjectForUserAccountRemoval(int $id): void
	{
		$project = $this->getProject($id);
		if (!$project) {
			return;
		}
		if ($project->isCompleted() || $project->isCancelled()) {
			return;
		}
		$qb = $this->db->getQueryBuilder();
		$qb->update('pc_projects')
			->set('status', $qb->createNamedParameter('Cancelled'))
			->set('updated_at', $qb->createNamedParameter((new \DateTime())->format('Y-m-d H:i:s')))
			->where($qb->expr()->eq('id', $qb->createNamedParameter($id, IQueryBuilder::PARAM_INT)));
		$qb->executeStatement();
	}

	public function deleteProject(int $id): bool
	{
		$project = $this->getProject($id);
		if (!$project) {
			throw new \Exception('Project not found');
		}

		// Cascade delete (time entries, team members) runs in the transaction below.
		// The deletion modal shows impact counts before the user confirms.

		// Start transaction for data integrity
		$this->db->beginTransaction();

		try {
			// Delete related time entries first
			$qb = $this->db->getQueryBuilder();
			$qb->delete('pc_time_entries')
				->where($qb->expr()->eq('project_id', $qb->createNamedParameter($id, IQueryBuilder::PARAM_INT)));
			$qb->executeStatement();

			// Delete project team members
			$qb = $this->db->getQueryBuilder();
			$qb->delete('pc_project_members')
				->where($qb->expr()->eq('project_id', $qb->createNamedParameter($id, IQueryBuilder::PARAM_INT)));
			$qb->executeStatement();

			// Delete the project itself
			$qb = $this->db->getQueryBuilder();
			$qb->delete('pc_projects')
				->where($qb->expr()->eq('id', $qb->createNamedParameter($id, IQueryBuilder::PARAM_INT)));
			$qb->executeStatement();

			// Commit transaction
			$this->db->commit();

			return true;
		} catch (\Exception $e) {
			// Rollback transaction on error
			$this->db->rollBack();
			throw $e;
		}
	}

	/**
	 * Search projects by name, description, or customer name.
	 *
	 * @return list<Project>
	 */
	public function searchProjects(string $query, ?string $userId = null, ?int $limit = null): array
	{
		$filters = ['search' => $query];
		if ($limit !== null && $limit > 0) {
			$filters['limit'] = $limit;
		}
		if ($userId !== null) {
			return $this->getUserScopedProjects($userId, $filters);
		}

		return $this->getProjects($filters);
	}

	/**
	 * Check if user can delete a project
	 *
	 * @param string $userId
	 * @param int $projectId
	 * @return bool
	 */
	public function canUserDeleteProject(string $userId, int $projectId): bool
	{
		$project = $this->getProject($projectId);
		if (!$project) {
			return false;
		}

		// System and app-level admins can delete all projects.
		if ($this->hasGlobalProjectAccess($userId)) {
			return true;
		}

		// Project creator can delete
		if ($project->getCreatedBy() === $userId) {
			return true;
		}

		return false;
	}

	/**
	 * Check if user can manage project members
	 *
	 * @param string $userId
	 * @param int $projectId
	 * @return bool
	 */
	public function canUserManageMembers(string $userId, int $projectId): bool
	{
		return $this->canUserDeleteProject($userId, $projectId);
	}

	public function canUserCreateProject(string $userId): bool
	{
		return $this->hasGlobalProjectAccess($userId);
	}

	public function canUserCreateCustomer(string $userId): bool
	{
		return $this->hasGlobalProjectAccess($userId);
	}

	public function canUserViewAllTimeEntries(string $userId): bool
	{
		return $this->hasGlobalProjectAccess($userId);
	}

	public function canManageSettings(string $userId): bool
	{
		return $this->hasGlobalProjectAccess($userId);
	}

	public function canManageOrganization(string $userId): bool
	{
		return $this->hasGlobalProjectAccess($userId);
	}

	/**
	 * Filter projects by various criteria
	 *
	 * @param array $filters
	 * @return array
	 */
	public function filterProjects(array $filters): array
	{
		return $this->getProjects($filters);
	}

	/**
	 * Get projects for specific customer
	 *
	 * @param int $customerId
	 * @return array
	 */
	public function getProjectsByCustomer(int $customerId): array
	{
		return $this->getProjects(['customer_id' => $customerId]);
	}

	/**
	 * Get projects by status
	 *
	 * @param string $status
	 * @return array
	 */
	public function getProjectsByStatus(string $status): array
	{
		return $this->getProjects(['status' => $status]);
	}

	/**
	 * Convenience helper: return projects visible to a given user, with arbitrary filters.
	 *
	 * @param array<string, mixed> $filters
	 * @return list<Project>
	 */
	public function getUserScopedProjects(string $userId, array $filters = []): array
	{
		$ids = $this->getAccessibleProjectIdListForUser($userId);
		if ($ids !== null) {
			$filters['id_in'] = $ids;
		}
		return $this->getProjects($filters);
	}

	/**
	 * Project IDs for a customer, intersected with what the user may access.
	 *
	 * @return list<int>|null null means "all projects for this customer" for global viewers
	 */
	public function getUserScopedProjectIdsForCustomer(string $userId, int $customerId): ?array
	{
		$accessibleIds = $this->getAccessibleProjectIdListForUser($userId);
		if ($accessibleIds === null) {
			return null;
		}

		$customerProjectIds = [];
		foreach ($this->getProjects(['customer_id' => $customerId]) as $project) {
			$customerProjectIds[] = (int) $project->getId();
		}

		if ($customerProjectIds === []) {
			return [];
		}

		$allowedMap = array_fill_keys($accessibleIds, true);
		$scoped = [];
		foreach ($customerProjectIds as $projectId) {
			if (isset($allowedMap[$projectId])) {
				$scoped[] = $projectId;
			}
		}

		return $scoped;
	}

	/**
	 * Check if user can access project
	 *
	 * @param string $userId
	 * @param int $projectId
	 * @return bool
	 */
	public function canUserAccessProject(string $userId, int $projectId): bool
	{
		$project = $this->getProject($projectId);
		if (!$project) {
			return false;
		}

		// System and app-level admins can access all projects.
		if ($this->hasGlobalProjectAccess($userId)) {
			return true;
		}

		// Project creator can access
		if ($project->getCreatedBy() === $userId) {
			return true;
		}

		// Team members can access
		$member = $this->getProjectMemberActive($projectId, $userId);
		return $member !== null;
	}

	/**
	 * Check if user can edit project
	 *
	 * @param string $userId
	 * @param int $projectId
	 * @return bool
	 */
	public function canUserEditProject(string $userId, int $projectId): bool
	{
		$project = $this->getProject($projectId);
		if (!$project) {
			return false;
		}

		// Cannot edit completed, cancelled, or archived project metadata (reactivation is a separate action)
		if ($project->isCompleted() || $project->isCancelled() || $project->isArchived()) {
			return false;
		}

		// System and app-level admins can edit all projects
		if ($this->hasGlobalProjectAccess($userId)) {
			return true;
		}

		// Project creator can edit
		if ($project->getCreatedBy() === $userId) {
			return true;
		}

		return false;
	}

	/**
	 * Whether ArbeitszeitCheck may create/update/delete a ProjectCheck billing row (pc_time_entries)
	 * for {@code $billableUserId} on {@code $projectId}, with {@code $actorUserId} performing the write.
	 *
	 * Rules:
	 * - Project exists and accepts new time (Active / On Hold).
	 * - Billable user must be allowed to log on the project (member/creator/admin access; for
	 *   {@see CostRateMode::PROJECT_MEMBER} pricing they must be an active team member).
	 * - Self-service: actor and billable user are the same → allowed when the billable checks pass.
	 * - Delegation (manager on behalf of employee): actor must be a ProjectCheck project editor
	 *   (creator or org/system app admin), not merely a fellow team member — defense in depth
	 *   together with ArbeitszeitCheck’s own manager–employee permission checks.
	 */
	public function mayBillArbeitszeitCheckTimeForUser(string $actorUserId, string $billableUserId, int $projectId): bool
	{
		$project = $this->getProject($projectId);
		if ($project === null || !$project->allowsTimeTracking()) {
			return false;
		}

		// The billable user must be allowed to log time on this project under the same
		// rules as the in-app form. canUserAddTimeEntryForProject also enforces the
		// PROJECT_MEMBER membership rule and the admin-override eligibility — keeping
		// the integration in lock-step with the UI prevents drift.
		if (!$this->canUserAddTimeEntryForProject($billableUserId, $projectId)) {
			return false;
		}

		if ($actorUserId === $billableUserId) {
			return true;
		}

		return $this->hasGlobalProjectAccess($actorUserId) || $this->canUserEditProject($actorUserId, $projectId);
	}

	/**
	 * Unified global-access check: Nextcloud system admins and delegated app administrators.
	 */
	private function hasGlobalProjectAccess(string $userId): bool
	{
		if ($this->isUserAdmin($userId)) {
			return true;
		}
		if ($this->accessControl === null) {
			return false;
		}
		return $this->accessControl->isSystemAdministrator($userId)
			|| $this->accessControl->canManageAppConfiguration($userId);
	}

	/**
	 * Org-wide settler (feature spec §8.1): NC admin or ProjectCheck app admin.
	 */
	public function canUserSettleAnywhere(string $userId): bool
	{
		return $this->hasGlobalProjectAccess($userId);
	}

	/**
	 * Whether the actor may settle (invoice / mark paid / exclude) entries on
	 * THIS project: global settler, project creator, or active member with the
	 * Manager role (spec D5/D5a).
	 */
	public function canUserSettleProject(string $userId, int $projectId): bool
	{
		if ($this->canUserSettleAnywhere($userId)) {
			return true;
		}

		$project = $this->getProject($projectId);
		if (!$project) {
			return false;
		}
		if ($project->getCreatedBy() === $userId) {
			return true;
		}

		$member = $this->getProjectMemberActive($projectId, $userId);
		return $member !== null && ProjectMemberRole::isManager($member->getRole());
	}

	/**
	 * Project ids the user may settle. null = all projects (global settler).
	 *
	 * @return list<int>|null
	 */
	public function getSettleableProjectIdListForUser(string $userId): ?array
	{
		if ($this->canUserSettleAnywhere($userId)) {
			return null;
		}

		$ids = [];

		$qb = $this->db->getQueryBuilder();
		$qb->select('p.id')
			->from('pc_projects', 'p')
			->where($qb->expr()->eq('p.created_by', $qb->createNamedParameter($userId)));
		$rs = $qb->executeQuery();
		while ($r = $rs->fetch()) {
			$ids[] = (int) $r['id'];
		}
		$rs->closeCursor();

		$qb = $this->db->getQueryBuilder();
		$qb->select('m.project_id')
			->from('pc_project_members', 'm')
			->where($qb->expr()->eq('m.user_id', $qb->createNamedParameter($userId)))
			->andWhere($qb->expr()->eq('m.role', $qb->createNamedParameter(ProjectMemberRole::MANAGER)))
			->andWhere($this->buildActiveMemberExpression($qb, 'm'));
		$rs = $qb->executeQuery();
		while ($r = $rs->fetch()) {
			$ids[] = (int) $r['project_id'];
		}
		$rs->closeCursor();

		return array_values(array_unique($ids));
	}

	/**
	 * UI chrome check: does the user get settlement controls anywhere at all?
	 */
	public function canUserSettleAnything(string $userId): bool
	{
		$ids = $this->getSettleableProjectIdListForUser($userId);
		return $ids === null || $ids !== [];
	}

	/**
	 * Whether the user may see this time entry (list inclusion / detail):
	 * owner, global viewer, or scoped settler on the entry's project (D5b).
	 */
	public function canUserViewTimeEntry(string $userId, \OCA\ProjectCheck\Db\TimeEntry $entry): bool
	{
		if ($entry->isOwnedBy($userId)) {
			return true;
		}
		if ($this->canUserViewAllTimeEntries($userId)) {
			return true;
		}
		return $this->canUserSettleProject($userId, (int) $entry->getProjectId());
	}

	/**
	 * Map of allowed status transitions (single source of truth for workflow)
	 *
	 * @return array<string, list<string>>
	 */
	private function getStatusTransitionMap(): array
	{
		return [
			'Active' => ['On Hold', 'Completed', 'Cancelled', 'Archived'],
			'On Hold' => ['Active', 'Completed', 'Cancelled', 'Archived'],
			'Archived' => ['Active', 'On Hold'],
			'Completed' => [],
			'Cancelled' => [],
		];
	}

	/**
	 * @param string $from
	 * @param string $to
	 * @return bool
	 */
	public function isStatusTransitionAllowed(string $from, string $to): bool
	{
		$map = $this->getStatusTransitionMap();
		if (!isset($map[$from])) {
			return false;
		}
		return in_array($to, $map[$from], true);
	}

	/**
	 * @param string $from
	 * @param string $to
	 * @throws \Exception
	 */
	private function assertStatusTransitionAllowed(string $from, string $to): void
	{
		if (!$this->isStatusTransitionAllowed($from, $to)) {
			throw new \Exception("Invalid status transition from '{$from}' to '{$to}'");
		}
	}

	/**
	 * Status values a project may change to from its current state
	 *
	 * @param string $currentStatus
	 * @return list<string>
	 */
	public function getAllowedStatusTargets(string $currentStatus): array
	{
		$map = $this->getStatusTransitionMap();

		return $map[$currentStatus] ?? [];
	}

	/**
	 * Whether the user may change this project's status (including reactivating from Archived)
	 *
	 * @param string $userId
	 * @param int $projectId
	 * @return bool
	 */
	public function canUserChangeProjectStatus(string $userId, int $projectId): bool
	{
		$project = $this->getProject($projectId);
		if (!$project) {
			return false;
		}

		// No transitions out of final states
		if ($project->isCompleted() || $project->isCancelled()) {
			return false;
		}

		// Archiving and other transitions use the same authority as project edit (creator / admin / project manager)
		// Reactivating an archived project uses the same rules
		if ($project->isArchived()) {
			// Same privilege level as deleting or fully managing the project
			return $this->canUserDeleteProject($userId, $projectId);
		}

		return $this->canUserEditProject($userId, $projectId);
	}

	/**
	 * Check if user is admin
	 *
	 * @param string $userId
	 * @return bool
	 */
	private function isUserAdmin(string $userId): bool
	{
		// Use Nextcloud's group-based admin check (users in the admin group)
		return $this->groupManager->isAdmin($userId);
	}

	/**
	 * Nextcloud "admin" group (not ProjectCheck org admin)
	 */
	public function isUserGroupAdmin(string $userId): bool
	{
		return $this->isUserAdmin($userId);
	}

	/**
	 * Get projects for specific user
	 *
	 * @param string $userId
	 * @return array
	 */
	public function getProjectsByUser(string $userId): array
	{
		$qb = $this->db->getQueryBuilder();
		$qb->select(...ProjectQueryColumns::qualified('p'))
			->from('pc_projects', 'p')
			->innerJoin('p', 'pc_project_members', 'pm', $qb->expr()->eq('p.id', 'pm.project_id'))
			->where($qb->expr()->eq('pm.user_id', $qb->createNamedParameter($userId)))
			->andWhere($this->buildActiveMemberExpression($qb, 'pm'))
			->orderBy('p.created_at', 'DESC');

		$result = $qb->executeQuery();
		$projects = [];

		while ($row = $result->fetch()) {
			$projects[] = $this->mapRowToProject($row);
		}

		$result->closeCursor();

		return $projects;
	}

	/**
	 * Get projects created by specific user
	 *
	 * @param string $userId
	 * @return array
	 */
	public function getProjectsCreatedByUser(string $userId): array
	{
		$qb = $this->db->getQueryBuilder();
		$qb->select(...ProjectQueryColumns::qualified('p'))
			->from('pc_projects', 'p')
			->where($qb->expr()->eq('p.created_by', $qb->createNamedParameter($userId)))
			->orderBy('p.created_at', 'DESC');

		$result = $qb->executeQuery();
		$projects = [];

		while ($row = $result->fetch()) {
			$projects[] = $this->mapRowToProject($row);
		}

		$result->closeCursor();

		return $projects;
	}

	/**
	 * Get all projects in the system
	 *
	 * @return array
	 */
	public function getAllProjects(): array
	{
		$qb = $this->db->getQueryBuilder();
		$qb->select(...ProjectQueryColumns::withExtra('p', 'c.name as customer_name'))
			->from('pc_projects', 'p')
			->leftJoin('p', 'pc_customers', 'c', $qb->expr()->eq('p.customer_id', 'c.id'))
			->orderBy('p.created_at', 'DESC');

		$result = $qb->executeQuery();
		$projects = [];

		while ($row = $result->fetch()) {
			$projects[] = $this->mapRowToProject($row);
		}

		$result->closeCursor();

		return $projects;
	}

	/**
	 * Add team member to project
	 *
	 * @param int $projectId
	 * @param string $userId
	 * @param string $role
	 * @param float|null $hourlyRate
	 * @return ProjectMember
	 * @throws \Exception
	 */
	public function addTeamMember(int $projectId, string $userId, string $role = self::DEFAULT_MEMBER_ROLE, ?float $hourlyRate = null, ?string $actorUserId = null): ProjectMember
	{
		$userId = trim($userId);
		// Only known roles are stored; anything unexpected demotes to Member so
		// no request payload can ever mint elevated roles (spec D5c). The caller
		// permission check below (canUserManageMembers) gates who may pass
		// Manager at all.
		if (!ProjectMemberRole::isValid($role)) {
			throw new \Exception('Invalid team member role');
		}
		$role = ProjectMemberRole::normalize($role);
		if ($userId === '') {
			throw new \Exception('User ID is required');
		}
		if ($hourlyRate !== null && $hourlyRate < 0) {
			throw new \Exception('Hourly rate must be a non-negative number');
		}

		$project = $this->getProject($projectId);
		if (!$project) {
			throw new \Exception('Project not found');
		}

		$costRateMode = $project->getCostRateMode();
		if ($costRateMode === CostRateMode::PROJECT_MEMBER) {
			if ($hourlyRate === null || $hourlyRate <= 0) {
				throw new \Exception('Enter an hourly rate for this person before adding them to the project.');
			}
		}

		if (!$project->isEditableState()) {
			throw new \Exception('Cannot change the team for a completed, cancelled, or archived project');
		}

		// Validate that user exists
		$targetUser = $this->userManager->get($userId);
		if (!$targetUser) {
			throw new \Exception('User not found');
		}

		if ($actorUserId !== null) {
			$actor = $this->userManager->get($actorUserId);
			if (!$actor || !$actor->isEnabled()) {
				throw new \Exception('User not authenticated');
			}
		} else {
			$actor = $this->userSession->getUser();
			if (!$actor) {
				throw new \Exception('User not authenticated');
			}
		}
		if (!$this->canUserManageMembers($actor->getUID(), $projectId)) {
			throw new \Exception('Access denied');
		}

		$existingMember = $this->getProjectMemberAnyState($projectId, $userId);
		if ($existingMember !== null) {
			if ($existingMember->isActiveMember()) {
				throw new \Exception('User is already assigned to this project');
			}
			$now = new \DateTime();
			$qb = $this->db->getQueryBuilder();
			$qb->update('pc_project_members')
				->set('member_state', $qb->createNamedParameter(ProjectMember::STATE_ACTIVE))
				->set('archived_at', $qb->createNamedParameter(null, IQueryBuilder::PARAM_NULL))
				->set('role', $qb->createNamedParameter($role))
				->set('hourly_rate', $hourlyRate === null
					? $qb->createNamedParameter(null, IQueryBuilder::PARAM_NULL)
					: $qb->createNamedParameter($hourlyRate))
				->set('assigned_at', $qb->createNamedParameter($now, IQueryBuilder::PARAM_DATETIME_MUTABLE))
				->set('assigned_by', $qb->createNamedParameter($actor->getUID()))
				->where($qb->expr()->eq('id', $qb->createNamedParameter($existingMember->getId(), IQueryBuilder::PARAM_INT)));
			$qb->executeStatement();
			$ref = $this->getProjectMemberAnyState($projectId, $userId);
			if ($ref !== null) {
				$this->seedMemberRateHistoryAfterAdd($project, $ref, $hourlyRate, $actor->getUID());
				return $ref;
			}
			return $existingMember;
		}

		$member = new ProjectMember();
		$member->setProjectId($projectId);
		$member->setUserId($userId);
		$member->setRole($role);
		$member->setHourlyRate($hourlyRate);
		$member->setAssignedAt(new \DateTime());
		$member->setAssignedBy($actor->getUID());
		$member->setMemberState(ProjectMember::STATE_ACTIVE);
		$member->setArchivedAt(null);

		$qb = $this->db->getQueryBuilder();
		$ins = [
			'project_id' => $qb->createNamedParameter($member->getProjectId(), IQueryBuilder::PARAM_INT),
			'user_id' => $qb->createNamedParameter($member->getUserId()),
			'role' => $qb->createNamedParameter($member->getRole()),
			'hourly_rate' => $hourlyRate === null
				? $qb->createNamedParameter(null, IQueryBuilder::PARAM_NULL)
				: $qb->createNamedParameter($member->getHourlyRate()),
			'assigned_at' => $qb->createNamedParameter($member->getAssignedAt(), IQueryBuilder::PARAM_DATETIME_MUTABLE),
			'assigned_by' => $qb->createNamedParameter($member->getAssignedBy()),
			'member_state' => $qb->createNamedParameter(ProjectMember::STATE_ACTIVE),
			'archived_at' => $qb->createNamedParameter(null, IQueryBuilder::PARAM_NULL),
		];
		$qb->insert('pc_project_members')
			->values($ins);

		try {
			$qb->executeStatement();
		} catch (\OCP\DB\Exception $e) {
			// Two concurrent adds of the same (project_id, user_id): the unique
			// index serializes the race — the loser takes the same
			// already-assigned branch the pre-check above would have taken.
			if ($e->getReason() === \OCP\DB\Exception::REASON_UNIQUE_CONSTRAINT_VIOLATION) {
				throw new \Exception('User is already assigned to this project');
			}
			throw $e;
		}
		$member->setId((int) $this->db->lastInsertId('pc_project_members'));

		$this->seedMemberRateHistoryAfterAdd($project, $member, $hourlyRate, $actor->getUID());

		return $member;
	}

	/**
	 * Append a new effective-dated rate for an active team member (project_member mode).
	 *
	 * @throws \Exception
	 */
	public function appendTeamMemberRate(
		int $projectId,
		string $userId,
		float $hourlyRate,
		string $effectiveFromYmd,
		string $actorUserId,
	): void {
		if ($this->projectMemberHourlyRateService === null) {
			throw new \Exception('Rate service unavailable');
		}
		$project = $this->getProject($projectId);
		if ($project === null) {
			throw new \Exception('Project not found');
		}
		if ($project->getCostRateMode() !== CostRateMode::PROJECT_MEMBER) {
			throw new \Exception('Per-person project rates are not enabled for this project');
		}
		if (!$this->canUserManageMembers($actorUserId, $projectId)) {
			throw new \Exception('Access denied');
		}
		$this->projectMemberHourlyRateService->appendRateRow(
			$projectId,
			$userId,
			$hourlyRate,
			$effectiveFromYmd,
			$actorUserId
		);
	}

	private function seedMemberRateHistoryAfterAdd(Project $project, ProjectMember $member, ?float $hourlyRate, string $actorUserId): void
	{
		if ($project->getCostRateMode() !== CostRateMode::PROJECT_MEMBER) {
			return;
		}
		if ($this->projectMemberHourlyRateService === null || $hourlyRate === null || $hourlyRate <= 0) {
			return;
		}
		$this->projectMemberHourlyRateService->seedInitialRateIfNeeded(
			(int) $project->getId(),
			(string) $member->getUserId(),
			$hourlyRate,
			$actorUserId
		);
	}

	/**
	 * Remove team member from project
	 *
	 * @param int $projectId
	 * @param string $userId
	 * @return bool
	 * @throws \Exception
	 */
	public function removeTeamMember(int $projectId, string $userId): bool
	{
		$project = $this->getProject($projectId);
		if (!$project) {
			throw new \Exception('Project not found');
		}
		if (!$project->isEditableState()) {
			throw new \Exception('Cannot change the team for a completed, cancelled, or archived project');
		}
		$sessionUser = $this->userSession->getUser();
		if (!$sessionUser) {
			throw new \Exception('User not authenticated');
		}
		if (!$this->canUserManageMembers($sessionUser->getUID(), $projectId)) {
			throw new \Exception('Access denied');
		}

		$member = $this->getProjectMemberActive($projectId, $userId);
		if (!$member) {
			throw new \Exception('Team member not found');
		}

		$qb = $this->db->getQueryBuilder();
		$qb->delete('pc_project_members')
			->where($qb->expr()->andX(
				$qb->expr()->eq('project_id', $qb->createNamedParameter($projectId, IQueryBuilder::PARAM_INT)),
				$qb->expr()->eq('user_id', $qb->createNamedParameter($userId))
			));

		$qb->executeStatement();

		return true;
	}

	/**
	 * Mark all active project team rows for a user as former (account removed). Preserves which projects they were on.
	 */
	public function archiveProjectMembershipsForDeletedUser(string $userId, \DateTimeInterface $at): int
	{
		if ($userId === '') {
			return 0;
		}
		$qb = $this->db->getQueryBuilder();
		$qb->update('pc_project_members')
			->set('member_state', $qb->createNamedParameter(ProjectMember::STATE_FORMER))
			->set('archived_at', $qb->createNamedParameter($at, IQueryBuilder::PARAM_DATETIME_MUTABLE))
			->where($qb->expr()->eq('user_id', $qb->createNamedParameter($userId)))
			->andWhere($qb->expr()->eq('member_state', $qb->createNamedParameter(ProjectMember::STATE_ACTIVE)));
		$result = $qb->executeStatement();
		return is_int($result) ? $result : 0;
	}

	/**
	 * Get project team members
	 *
	 * @param int $projectId
	 * @return array
	 */
	public function getProjectTeam(int $projectId): array
	{
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from('pc_project_members')
			->where($qb->expr()->eq('project_id', $qb->createNamedParameter($projectId, IQueryBuilder::PARAM_INT)))
			->orderBy('user_id', 'ASC');

		$result = $qb->executeQuery();
		$members = [];

		while ($row = $result->fetch()) {
			$members[] = $this->mapRowToProjectMember($row);
		}

		$result->closeCursor();

		usort($members, static function (ProjectMember $a, ProjectMember $b): int {
			$fa = $a->isFormerMember() ? 1 : 0;
			$fb = $b->isFormerMember() ? 1 : 0;
			if ($fa !== $fb) {
				return $fa <=> $fb;
			}
			return strcasecmp((string)$a->getUserId(), (string)$b->getUserId());
		});

		return $members;
	}

	/**
	 * Active vs former team members (e.g. project detail UI).
	 *
	 * @return array{active: list<ProjectMember>, former: list<ProjectMember>}
	 */
	public function getProjectTeamGrouped(int $projectId): array
	{
		$all = $this->getProjectTeam($projectId);
		$active = [];
		$former = [];
		foreach ($all as $m) {
			if ($m->isFormerMember()) {
				$former[] = $m;
			} else {
				$active[] = $m;
			}
		}
		return ['active' => $active, 'former' => $former];
	}

	/**
	 * @return string a valid `users.uid` in the instance, or `system` as last resort
	 */
	public function getSuccessorUserIdForReassignment(string $excludedUserId): string
	{
		if ($this->accessControl !== null) {
			foreach ($this->accessControl->getAppAdminUserIds() as $id) {
				if ($id === $excludedUserId) {
					continue;
				}
				if ($this->userManager->get($id) !== null) {
					return $id;
				}
			}
		}
		$g = $this->groupManager->get('admin');
		if ($g !== null) {
			foreach ($g->getUsers() as $u) {
				$id = $u->getUID();
				if ($id === $excludedUserId) {
					continue;
				}
				return $id;
			}
		}
		return 'system';
	}

	/**
	 * Reassign `created_by` for projects and customers that pointed at a deleted account.
	 */
	public function reassignCreatorshipFromDeletedUser(string $deletedId, string $newOwnerId): void
	{
		$now = (new \DateTime())->format('Y-m-d H:i:s');
		$qb = $this->db->getQueryBuilder();
		$qb->update('pc_projects')
			->set('created_by', $qb->createNamedParameter($newOwnerId))
			->set('updated_at', $qb->createNamedParameter($now, IQueryBuilder::PARAM_STR))
			->where($qb->expr()->eq('created_by', $qb->createNamedParameter($deletedId)));
		$qb->executeStatement();

		$qb2 = $this->db->getQueryBuilder();
		$qb2->update('pc_customers')
			->set('created_by', $qb2->createNamedParameter($newOwnerId))
			->set('updated_at', $qb2->createNamedParameter($now, IQueryBuilder::PARAM_STR))
			->where($qb2->expr()->eq('created_by', $qb2->createNamedParameter($deletedId)));
		$qb2->executeStatement();
	}

	/**
	 * Get specific project member
	 *
	 * @param int $projectId
	 * @param string $userId
	 * @return ProjectMember|null
	 */
	private function getProjectMemberActive(int $projectId, string $userId): ?ProjectMember
	{
		return $this->getProjectMemberByState($projectId, $userId, ProjectMember::STATE_ACTIVE);
	}

	private function getProjectMemberAnyState(int $projectId, string $userId): ?ProjectMember
	{
		return $this->getProjectMemberByState($projectId, $userId, null);
	}

	private function getProjectMemberByState(int $projectId, string $userId, ?string $memberState): ?ProjectMember
	{
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from('pc_project_members')
			->where($qb->expr()->andX(
				$qb->expr()->eq('project_id', $qb->createNamedParameter($projectId, IQueryBuilder::PARAM_INT)),
				$qb->expr()->eq('user_id', $qb->createNamedParameter($userId))
			));
		if ($memberState !== null) {
			if ($memberState === ProjectMember::STATE_ACTIVE) {
				$qb->andWhere($this->buildActiveMemberExpression($qb));
			} else {
				$qb->andWhere($qb->expr()->eq('member_state', $qb->createNamedParameter($memberState)));
			}
		}

		$result = $qb->executeQuery();
		$row = $result->fetch();
		$result->closeCursor();

		if (!$row) {
			return null;
		}

		return $this->mapRowToProjectMember($row);
	}

	/**
	 * Change project status with validation
	 *
	 * @param int $projectId
	 * @param string $newStatus
	 * @return Project
	 * @throws \Exception
	 */
	public function changeProjectStatus(int $projectId, string $newStatus): Project
	{
		$project = $this->getProject($projectId);
		if (!$project) {
			throw new \Exception('Project not found');
		}

		$newStatus = trim($newStatus);
		$currentStatus = (string)$project->getStatus();

		if (!in_array($newStatus, self::PROJECT_STATUSES, true)) {
			throw new \Exception('Invalid status value');
		}

		$this->assertStatusTransitionAllowed($currentStatus, $newStatus);

		$user = $this->userSession->getUser();
		if (!$user) {
			throw new \Exception('User not authenticated');
		}

		$qb = $this->db->getQueryBuilder();
		$qb->update('pc_projects')
			->set('status', $qb->createNamedParameter($newStatus))
			->set('updated_at', $qb->createNamedParameter((new \DateTime())->format('Y-m-d H:i:s')))
			->where($qb->expr()->eq('id', $qb->createNamedParameter($projectId, IQueryBuilder::PARAM_INT)));

		$qb->executeStatement();

		$project->setStatus($newStatus);
		$project->setUpdatedAt(new \DateTime());



		return $project;
	}

	/**
	 * Update team member role
	 *
	 * @param int $projectId
	 * @param string $userId
	 * @param string $newRole
	 * @return ProjectMember
	 * @throws \Exception
	 */
	public function updateTeamMemberRole(int $projectId, string $userId, string $newRole): ProjectMember
	{
		$sessionUser = $this->userSession->getUser();
		if (!$sessionUser) {
			throw new \Exception('User not authenticated');
		}
		// Role assignment uses the member-management privilege (creator /
		// global admin). Managers do not inherit it, and members can never
		// promote themselves (feature spec D5c).
		if (!$this->canUserManageMembers($sessionUser->getUID(), $projectId)) {
			throw new \Exception('Access denied');
		}

		if (!ProjectMemberRole::isValid($newRole)) {
			throw new \Exception('Invalid team member role');
		}
		$newRole = ProjectMemberRole::normalize($newRole);

		$member = $this->getProjectMemberActive($projectId, $userId);
		if (!$member) {
			throw new \Exception('Team member not found');
		}
		if ($member->isFormerMember()) {
			throw new \Exception('Cannot change the role of a former team member');
		}

		// Target the exact active membership row by primary key so historical
		// (former-member) rows for the same user/project are never touched.
		$qb = $this->db->getQueryBuilder();
		$qb->update('pc_project_members')
			->set('role', $qb->createNamedParameter($newRole))
			->where($qb->expr()->eq('id', $qb->createNamedParameter((int) $member->getId(), IQueryBuilder::PARAM_INT)));

		$qb->executeStatement();

		$member->setRole($newRole);

		return $member;
	}

	/**
	 * Get all projects a user is assigned to
	 *
	 * @param string $userId
	 * @return array
	 */
	public function getUserProjects(string $userId): array
	{
		$qb = $this->db->getQueryBuilder();
		$qb->select(...ProjectQueryColumns::qualified('p'))
			->from('pc_projects', 'p')
			->innerJoin('p', 'pc_project_members', 'pm', $qb->expr()->eq('p.id', 'pm.project_id'))
			->where($qb->expr()->eq('pm.user_id', $qb->createNamedParameter($userId)))
			->andWhere($this->buildActiveMemberExpression($qb, 'pm'))
			->orderBy('p.created_at', 'DESC');

		$result = $qb->executeQuery();
		$projects = [];

		while ($row = $result->fetch()) {
			$projects[] = $this->mapRowToProject($row);
		}

		$result->closeCursor();

		return $projects;
	}

	/**
	 * Backward-compatible active-member check.
	 * Legacy rows from pre-member_state rollout can have NULL/empty state and must count as active.
	 */
	private function buildActiveMemberExpression(IQueryBuilder $qb, string $alias = ''): \OCP\DB\QueryBuilder\ICompositeExpression
	{
		$field = $alias !== '' ? $alias . '.member_state' : 'member_state';
		return $qb->expr()->orX(
			$qb->expr()->eq($field, $qb->createNamedParameter(ProjectMember::STATE_ACTIVE)),
			$qb->expr()->isNull($field),
			$qb->expr()->eq($field, $qb->createNamedParameter(''))
		);
	}

	/**
	 * Get all team members for projects created by the given user.
	 *
	 * @param string $managerId
	 * @return array
	 */
	public function getTeamMembers(string $managerId): array
	{
		$qb = $this->db->getQueryBuilder();
		$qb->select('pm.user_id', 'pm.role', 'pm.hourly_rate', 'p.name as project_name')
			->from('pc_project_members', 'pm')
			->innerJoin('pm', 'pc_projects', 'p', $qb->expr()->eq('pm.project_id', 'p.id'))
			->where($qb->expr()->eq('p.created_by', $qb->createNamedParameter($managerId)))
			->andWhere($qb->expr()->neq('pm.user_id', $qb->createNamedParameter($managerId)))
			->orderBy('pm.user_id', 'ASC');

		$result = $qb->executeQuery();
		$teamMembers = [];

		while ($row = $result->fetch()) {
			$userId = $row['user_id'];
			if (!isset($teamMembers[$userId])) {
				$teamMembers[$userId] = [
					'user_id' => $userId,
					'user_name' => $userId, // In a real implementation, you'd get the display name
					'role' => $row['role'],
					'hourly_rate' => $row['hourly_rate'],
					'projects' => []
				];
			}
			$teamMembers[$userId]['projects'][] = $row['project_name'];
		}

		$result->closeCursor();

		return array_values($teamMembers);
	}

	/**
	 * Validate project data
	 *
	 * @param array $data
	 * @param int|null $projectId
	 * @param bool $pricingTouched When false on update, allow legacy rows that
	 *        already have budget>0 with rate≤0 so name/status/etc. can still save.
	 *        Pricing changes (or create) always enforce the rate invariant.
	 * @throws \Exception
	 */
	private function validateProjectData(array &$data, ?int $projectId = null, bool $pricingTouched = true): void
	{
		// strict_types: strlen()/CostRateMode::normalize()/date parsing below
		// detonate on non-string values (TypeError → 500 on crafted input).
		// Reject them as a validation error before any of that runs.
		foreach (['name', 'short_description', 'detailed_description', 'category', 'priority',
			'status', 'start_date', 'end_date', 'tags', 'project_type', 'cost_rate_mode'] as $field) {
			if (array_key_exists($field, $data) && $data[$field] !== null && !is_string($data[$field])) {
				throw new \Exception("Field '{$field}' must be a string");
			}
		}

		// Normalize leading/trailing whitespace on the project name so that
		// stray spaces (e.g. copy/paste artefacts) cannot push a project to
		// the top of alphabetically-sorted dropdowns. The trimmed value is
		// propagated back to the caller via the by-reference parameter so
		// downstream `setName(...)` / UPDATE column writes also persist the
		// normalized form. We intentionally only trim `name` here; other
		// text fields may legitimately contain leading whitespace (e.g.
		// indented detailed descriptions).
		if (isset($data['name']) && is_string($data['name'])) {
			$data['name'] = trim($data['name']);
		}

		// Bachus: empty short description defaults to the project name so
		// create does not force users to type the same idea twice.
		$shortRaw = $data['short_description'] ?? '';
		$short = is_string($shortRaw) ? trim($shortRaw) : '';
		if ($short === '' && isset($data['name']) && is_string($data['name']) && $data['name'] !== '') {
			$data['short_description'] = $data['name'];
		} elseif (is_string($shortRaw)) {
			$data['short_description'] = $short;
		}

		$requiredFields = ['name', 'short_description', 'customer_id'];

		foreach ($requiredFields as $field) {
			if (!isset($data[$field]) || empty($data[$field])) {
				throw new \Exception("Field '{$field}' is required");
			}
		}
		if (!is_numeric($data['customer_id']) || (int)$data['customer_id'] <= 0) {
			throw new \Exception('Customer is required');
		}
		$customerId = (int)$data['customer_id'];
		$qb = $this->db->getQueryBuilder();
		$qb->select('id')
			->from('pc_customers')
			->where($qb->expr()->eq('id', $qb->createNamedParameter($customerId, IQueryBuilder::PARAM_INT)));
		$exists = $qb->executeQuery()->fetchOne();
		if ($exists === false) {
			throw new \Exception('Customer not found');
		}

		if (strlen($data['name']) > 100) {
			throw new \Exception('Project name must be 100 characters or less');
		}

		if (strlen($data['short_description']) > 500) {
			throw new \Exception('Short description must be 500 characters or less');
		}

		if (isset($data['detailed_description']) && strlen($data['detailed_description']) > 2000) {
			throw new \Exception('Detailed description must be 2000 characters or less');
		}

		// Validate budget and rate fields (optional but if provided, must be valid)
		foreach (['hourly_rate', 'total_budget'] as $decimalField) {
			if (!array_key_exists($decimalField, $data)) {
				continue;
			}
			try {
				$coerced = FormDecimal::coerce($data[$decimalField]);
			} catch (\InvalidArgumentException $e) {
				throw new \Exception(ucfirst(str_replace('_', ' ', $decimalField)) . ' must be a non-negative number');
			}
			if ($coerced < 0) {
				throw new \Exception(ucfirst(str_replace('_', ' ', $decimalField)) . ' must be a non-negative number');
			}
			$data[$decimalField] = $coerced;
		}

		// Minimum capacity check only when a rate is used for estimation (project or planning rate).
		if (
			isset($data['hourly_rate']) && is_numeric($data['hourly_rate']) && (float) $data['hourly_rate'] > 0
			&& isset($data['total_budget']) && is_numeric($data['total_budget']) && (float) $data['total_budget'] > 0
		) {
			$mode = CostRateMode::normalize($data['cost_rate_mode'] ?? CostRateMode::DEFAULT);
			$availableHours = ProjectCapacity::storedAvailableHours((float) $data['total_budget'], (float) $data['hourly_rate'], $mode);
			if ($availableHours > 0 && $availableHours < 0.5) {
				throw new \Exception('Budget too low for the specified hourly rate');
			}
		}

		// Validate date range if both dates are provided
		if (
			isset($data['start_date']) && !empty($data['start_date']) &&
			isset($data['end_date']) && !empty($data['end_date'])
		) {
			$startDate = SafeDateTime::fromOptional($data['start_date']);
			$endDate = SafeDateTime::fromOptional($data['end_date']);
			if ($startDate === null || $endDate === null) {
				throw new \Exception('Invalid start or end date');
			}
			// Same-day projects are allowed; the form hint and client-side
			// validation both promise "on or after the start date".
			if ($endDate < $startDate) {
				throw new \Exception('End date must be on or after the start date');
			}
		}

		if (isset($data['status']) && !in_array($data['status'], self::PROJECT_STATUSES, true)) {
			throw new \Exception('Invalid status value');
		}

		$validPriorities = ['Low', 'Medium', 'High', 'Critical'];
		if (isset($data['priority']) && !in_array($data['priority'], $validPriorities)) {
			throw new \Exception('Invalid priority value');
		}

		$validProjectTypes = ['client', 'admin', 'sales', 'customer', 'product', 'meeting', 'internal', 'research', 'training', 'other'];
		if (isset($data['project_type']) && !in_array($data['project_type'], $validProjectTypes)) {
			throw new \Exception('Invalid project type value');
		}

		$mode = CostRateMode::normalize($data['cost_rate_mode'] ?? CostRateMode::DEFAULT);
		$data['cost_rate_mode'] = $mode;

		$budget = isset($data['total_budget']) ? (float) $data['total_budget'] : 0.0;
		$rate = isset($data['hourly_rate']) ? (float) $data['hourly_rate'] : 0.0;
		if ($mode === CostRateMode::PROJECT && $budget > 0 && $rate <= 0 && $pricingTouched) {
			throw new \Exception('Hourly rate is required when the project has a budget in project-rate mode');
		}
	}

	/**
	 * Whether staged pricing fields differ from what is already stored.
	 * Used so name/status-only saves are not blocked by a legacy invalid
	 * budget>0 + rate≤0 row — while budget/rate changes still enforce the rate.
	 *
	 * @param array<string, mixed> $staged
	 */
	private function pricingFieldsDifferFromStored(
		array $staged,
		float $existingBudget,
		float $existingRate,
		string $existingMode
	): bool {
		if (array_key_exists('cost_rate_mode', $staged)
			&& CostRateMode::normalize((string) $staged['cost_rate_mode']) !== $existingMode
		) {
			return true;
		}
		if (array_key_exists('total_budget', $staged)
			&& abs((float) $staged['total_budget'] - $existingBudget) > 0.00001
		) {
			return true;
		}
		if (array_key_exists('hourly_rate', $staged)
			&& abs((float) $staged['hourly_rate'] - $existingRate) > 0.00001
		) {
			return true;
		}

		return false;
	}

	/**
	 * Map database row to Project entity
	 *
	 * @param array $row
	 * @return Project
	 */
	private function mapRowToProject(array $row): Project
	{
		$project = new Project();
		$project->setId($row['id']);
		$project->setName($row['name']);
		$project->setShortDescription($row['short_description']);
		$project->setDetailedDescription($row['detailed_description']);
		$project->setCustomerId($row['customer_id']);
		$project->setCustomerName($row['customer_name'] ?? '');
		$project->setHourlyRate($row['hourly_rate']);
		$project->setTotalBudget($row['total_budget']);
		$project->setAvailableHours($row['available_hours']);
		$project->setCategory($row['category']);
		$project->setPriority($row['priority']);
		$project->setStatus($row['status']);
		$project->setStartDate(SafeDateTime::fromOptional($row['start_date'] ?? null));
		$project->setEndDate(SafeDateTime::fromOptional($row['end_date'] ?? null));
		$project->setTags($row['tags']);
		$project->setProjectType($row['project_type'] ?? 'client');
		$project->setCostRateMode($row['cost_rate_mode'] ?? CostRateMode::DEFAULT);
		$project->setCreatedBy($row['created_by']);
		$project->setCreatedAt(SafeDateTime::fromRequired($row['created_at'] ?? null, 'projects.created_at'));
		$project->setUpdatedAt(SafeDateTime::fromRequired($row['updated_at'] ?? null, 'projects.updated_at'));
		$project->setStlOpenHours((float) ($row['stl_open_hours'] ?? 0));
		$project->setStlInvoicedHours((float) ($row['stl_invoiced_hours'] ?? 0));
		$project->setStlPaidHours((float) ($row['stl_paid_hours'] ?? 0));
		$project->setStlExcludedHours((float) ($row['stl_excluded_hours'] ?? 0));
		$project->setStlOpenAmount((float) ($row['stl_open_amount'] ?? 0));
		$project->setStlInvoicedAmount((float) ($row['stl_invoiced_amount'] ?? 0));
		$project->setStlPaidAmount((float) ($row['stl_paid_amount'] ?? 0));
		$project->setStlExcludedAmount((float) ($row['stl_excluded_amount'] ?? 0));
		$project->setStlUpdatedAt(SafeDateTime::fromOptional($row['stl_updated_at'] ?? null));

		return $project;
	}

	/**
	 * Map database row to ProjectMember entity
	 *
	 * @param array $row
	 * @return ProjectMember
	 */
	private function mapRowToProjectMember(array $row): ProjectMember
	{
		$member = new ProjectMember();
		$member->setId($row['id']);
		$member->setProjectId($row['project_id']);
		$member->setUserId($row['user_id']);
		$member->setRole($row['role']);
		$member->setHourlyRate($row['hourly_rate']);
		$member->setAssignedAt(SafeDateTime::fromRequired($row['assigned_at'] ?? null, 'project_members.assigned_at'));
		$member->setAssignedBy($row['assigned_by']);
		$member->setMemberState((string)($row['member_state'] ?? ProjectMember::STATE_ACTIVE));
		$member->setArchivedAt(SafeDateTime::fromOptional($row['archived_at'] ?? null));

		return $member;
	}

	/**
	 * Merge provided update data with the current project to support partial updates.
	 *
	 * @param Project $project
	 * @param array $data
	 * @return array
	 */
	private function mergeWithExistingProjectData(Project $project, array $data): array
	{
		$currentData = [
			'name' => $project->getName(),
			'short_description' => $project->getShortDescription(),
			'detailed_description' => $project->getDetailedDescription(),
			'customer_id' => $project->getCustomerId(),
			'hourly_rate' => $project->getHourlyRate(),
			'total_budget' => $project->getTotalBudget(),
			'available_hours' => $project->getAvailableHours(),
			'category' => $project->getCategory(),
			'priority' => $project->getPriority(),
			'status' => $project->getStatus(),
			'start_date' => $project->getStartDate() ? $project->getStartDate()->format('Y-m-d') : null,
			'end_date' => $project->getEndDate() ? $project->getEndDate()->format('Y-m-d') : null,
			'tags' => $project->getTags(),
			'project_type' => $project->getProjectType(),
			'cost_rate_mode' => $project->getCostRateMode(),
		];

		$mergedData = array_merge($currentData, $data);

		// Normalize DateTime objects back to strings for validation/DB writes
		foreach (['start_date', 'end_date'] as $dateField) {
			if ($mergedData[$dateField] instanceof \DateTimeInterface) {
				$mergedData[$dateField] = $mergedData[$dateField]->format('Y-m-d');
			}
		}

		return $mergedData;
	}

	/**
	 * Get total project count
	 *
	 * @return int
	 */
	public function getTotalProjectCount(): int
	{
		$qb = $this->db->getQueryBuilder();
		$qb->select($qb->createFunction('COUNT(*)'))
			->from('pc_projects');

		$result = $qb->executeQuery();
		$count = $result->fetchOne();
		$result->closeCursor();

		return (int) $count;
	}

	/**
	 * Parse European date format (dd.mm.yyyy) or ISO (yyyy-mm-dd) strictly.
	 *
	 * Returns null for absent input; throws for anything present but invalid.
	 * Storing NULL for garbage input silently drops the user's date, and
	 * \DateTime would normalize impossible dates ("2026-02-30" → March 2nd).
	 *
	 * @param mixed $dateString Request-sourced value; non-strings are rejected
	 * @return \DateTime|null
	 * @throws \Exception on unparseable or impossible dates
	 */
	private function parseEuropeanDate(mixed $dateString): ?\DateTime
	{
		if ($dateString === null || (is_string($dateString) && trim($dateString) === '')) {
			return null;
		}

		if (is_string($dateString) && preg_match('/^(\d{2})\.(\d{2})\.(\d{4})$/', $dateString, $matches)) {
			// European format: dd.mm.yyyy
			$day = (int)$matches[1];
			$month = (int)$matches[2];
			$year = (int)$matches[3];
		} elseif (is_string($dateString) && preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $dateString, $matches)) {
			// ISO format: yyyy-mm-dd
			$year = (int)$matches[1];
			$month = (int)$matches[2];
			$day = (int)$matches[3];
		} else {
			throw new \Exception('Invalid start or end date');
		}

		if (!checkdate($month, $day, $year)) {
			throw new \Exception('Invalid start or end date');
		}

		return new \DateTime(sprintf('%04d-%02d-%02d', $year, $month, $day));
	}
}
