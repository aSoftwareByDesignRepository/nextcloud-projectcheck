<?php

/**
 * Customer detail template for projectcheck app
 *
 * @copyright Copyright (c) 2024, Nextcloud GmbH
 * @license AGPL-3.0-or-later
 */

use OCP\Util;

Util::addStyle('projectcheck', 'projects');
Util::addStyle('projectcheck', 'customers');
Util::addStyle('projectcheck', 'budget-alerts');
Util::addStyle('projectcheck', 'navigation');
Util::addStyle('projectcheck', 'common/progress-bars');
Util::addStyle('projectcheck', 'common/accessibility');
Util::addStyle('projectcheck', 'common/stats-panel');
Util::addStyle('projectcheck', 'common/list-table');
Util::addStyle('projectcheck', 'common/productivity');
// Last: single-column detail stack (overrides legacy 2-col content-grid).
Util::addStyle('projectcheck', 'common/detail-layout');
?>

<?php include __DIR__ . '/common/navigation.php'; ?>
<?php
$fmt = $_['fmt'] ?? null;
$currencyCode = isset($_['orgCurrency']) && is_string($_['orgCurrency']) ? strtoupper(trim($_['orgCurrency'])) : 'EUR';
if (preg_match('/^[A-Z]{3}$/', $currencyCode) !== 1) {
	$currencyCode = 'EUR';
}
$canEditCustomer = !empty($_['canEditCustomer']);
$canCreateProject = !empty($_['canCreateProject']);
$keyTotalProjects = (int)($_['keyTotalProjects'] ?? 0);
$keyActiveProjects = (int)($_['keyActiveProjects'] ?? 0);
$keyTotalHours = (float)($_['keyTotalHours'] ?? 0);
$keyBudgetUsed = (float)($_['keyBudgetUsed'] ?? 0);
$keyTotalBudget = (float)($_['keyTotalBudget'] ?? 0);
$keyEntryCount = (int)($_['keyEntryCount'] ?? 0);
?>

<?php
$pageId = 'customer-detail';
$pageTitle = $customer->getName();
$pageHelp = $l->t('Customer details and associated projects');
ob_start(); ?>
						<div class="customer-meta">
							<?php if ($customer->getEmail()): ?>
								<div class="meta-item">
									<span data-lucide="mail" class="lucide-icon" aria-hidden="true"></span>
									<a href="mailto:<?php p($customer->getEmail()); ?>"><?php p($customer->getEmail()); ?></a>
								</div>
							<?php endif; ?>
							<?php if ($customer->getPhone()): ?>
								<div class="meta-item">
									<span data-lucide="phone" class="lucide-icon" aria-hidden="true"></span>
									<a href="tel:<?php p($customer->getPhone()); ?>"><?php p($customer->getPhone()); ?></a>
								</div>
							<?php endif; ?>
						</div>
<?php
$pageHeaderMetaHtml = ob_get_clean();
ob_start(); ?>
					<?php if ($canCreateProject): ?>
					<a href="<?php p($urlGenerator->linkToRoute('projectcheck.project.create', ['customer_id' => $customer->getId()])); ?>"
						class="button primary">
						<span data-lucide="plus" class="lucide-icon" aria-hidden="true"></span>
						<?php p($l->t('New Project')); ?>
					</a>
					<?php endif; ?>
					<?php if ($canEditCustomer): ?>
					<a href="<?php p($urlGenerator->linkToRoute('projectcheck.customer.edit', ['id' => $customer->getId()])); ?>"
						class="button secondary">
						<span data-lucide="edit" class="lucide-icon" aria-hidden="true"></span>
						<?php p($l->t('Edit Customer')); ?>
					</a>
					<?php endif; ?>
<?php
$pageHeaderActionsHtml = ob_get_clean();
$pageHeaderActionsLabel = $l->t('Customer actions');
include __DIR__ . '/common/page-start.php';
?>
<?php
$crmLink = $_['crmLink'] ?? ['state' => 'sibling_unavailable', 'label' => '', 'deepLink' => null];
$crmState = (string)($crmLink['state'] ?? 'sibling_unavailable');
$crmBadgeMod = $crmState === 'linked' ? 'success' : ($crmState === 'not_linked' ? 'info' : 'neutral');
?>
		<section class="section pc-section" id="pc-crm-link" aria-labelledby="pc-crm-link-title">
			<div class="section-header">
				<h3 id="pc-crm-link-title"><?php p($l->t('CustomerCheck')); ?></h3>
			</div>
			<div class="section-content">
				<p>
					<span class="pc-badge pc-badge--<?php p($crmBadgeMod); ?>"><?php
						if ($crmState === 'linked') {
							p($l->t('Linked'));
						} elseif ($crmState === 'not_linked') {
							p($l->t('Not linked'));
						} else {
							p($l->t('Unavailable'));
						}
					?></span>
					<?php p((string)($crmLink['label'] ?? '')); ?>
				</p>
				<?php if ($crmState === 'linked' && !empty($crmLink['deepLink'])): ?>
					<p><a class="button" style="min-height:44px;display:inline-flex;align-items:center;" href="<?php p((string)$crmLink['deepLink']); ?>"><?php p($l->t('Open CRM company')); ?></a></p>
				<?php elseif ($crmState === 'not_linked'): ?>
					<p class="hint"><?php p($l->t('Link this customer from CustomerCheck when the CRM hub is installed.')); ?></p>
				<?php endif; ?>
			</div>
		</section>
		<!-- Breadcrumb Navigation -->
		<div class="breadcrumb-container">
			<nav class="breadcrumb" aria-label="<?php p($l->t('Breadcrumb')); ?>">
				<ol>
					<li><a href="<?php p($urlGenerator->linkToRoute('projectcheck.customer.index')); ?>"><?php p($l->t('Customers')); ?></a></li>
					<li aria-current="page"><?php p($customer->getName()); ?></li>
				</ol>
			</nav>
		</div>

		<div class="section pc-section" role="status" aria-live="polite">
			<div class="section-content">
				<div class="pc-scope-banner">
					<div class="pc-scope-banner__icon">
						<i data-lucide="info" class="lucide-icon primary" aria-hidden="true"></i>
					</div>
					<div class="pc-scope-banner__content">
						<h3><?php p($l->t('Visible data only')); ?></h3>
						<p><?php p($l->t('This page only includes projects and statistics you are allowed to access for this customer.')); ?></p>
					</div>
				</div>
			</div>
		</div>

		<!-- Key figures (SSR — same strip as project detail) -->
		<section class="section stats-section pc-stats-panel pc-section" aria-labelledby="customer-detail-stats-title">
			<div class="section-header">
				<h3 id="customer-detail-stats-title"><i data-lucide="bar-chart-3" class="lucide-icon primary" aria-hidden="true"></i> <?php p($l->t('Key figures')); ?></h3>
				<p><?php p($l->t('Customer status at a glance')); ?></p>
			</div>
			<div class="section-content">
				<div class="stats-container">
					<div class="stat-card">
						<div class="stat-icon">
							<span data-lucide="folder" class="lucide-icon" aria-hidden="true"></span>
						</div>
						<div class="stat-content">
							<div class="stat-number"><?php p($keyTotalProjects); ?></div>
							<div class="stat-label"><?php p($l->t('Total projects')); ?></div>
							<div class="stat-sub"><?php p($l->t('%s active', [(string)$keyActiveProjects])); ?></div>
						</div>
					</div>
					<div class="stat-card">
						<div class="stat-icon">
							<span data-lucide="clock" class="lucide-icon" aria-hidden="true"></span>
						</div>
						<div class="stat-content">
							<div class="stat-number"><?php p($fmt ? $fmt->hours($keyTotalHours) : number_format($keyTotalHours, 1) . 'h'); ?></div>
							<div class="stat-label"><?php p($l->t('Total hours')); ?></div>
						</div>
					</div>
					<div class="stat-card">
						<div class="stat-icon">
							<span data-lucide="euro" class="lucide-icon" aria-hidden="true"></span>
						</div>
						<div class="stat-content">
							<div class="stat-number"><?php p($fmt ? $fmt->currency($keyBudgetUsed) : $currencyCode . ' ' . number_format($keyBudgetUsed, 2)); ?></div>
							<div class="stat-label"><?php p($l->t('Budget used')); ?></div>
							<?php if ($keyTotalBudget > 0): ?>
								<div class="stat-sub">
									<?php p($l->t('%s total budget', [$fmt ? $fmt->currency($keyTotalBudget) : $currencyCode . ' ' . number_format($keyTotalBudget, 2)])); ?>
								</div>
							<?php endif; ?>
						</div>
					</div>
					<div class="stat-card">
						<div class="stat-icon">
							<span data-lucide="calendar" class="lucide-icon" aria-hidden="true"></span>
						</div>
						<div class="stat-content">
							<div class="stat-number"><?php p($keyEntryCount); ?></div>
							<div class="stat-label"><?php p($l->t('Time entries')); ?></div>
						</div>
					</div>
				</div>
			</div>
		</section>

		<!-- Yearly Performance Dashboard -->
		<?php if (!empty($yearlyStats)): ?>
			<section class="section yearly-stats-section pc-section" aria-labelledby="pc-customer-yearly-heading">
				<div class="section-header">
					<h3 id="pc-customer-yearly-heading"><i data-lucide="calendar" class="lucide-icon primary" aria-hidden="true"></i> <?php p($l->t('Year by year')); ?></h3>
					<p><?php p($l->t('Hours and costs grouped by calendar year.')); ?></p>
				</div>
				<div class="section-content">
					<div class="yearly-stats-container">
						<?php
						// Local totals only — do not shadow page-level key-figure hours.
						$yearlyHoursSum = array_sum(array_column($yearlyStats, 'total_hours'));
						$yearlyCostSum = array_sum(array_column($yearlyStats, 'total_cost'));
						?>
						<?php foreach ($yearlyStats as $yearData): ?>
							<div class="yearly-stat-card">
								<div class="yearly-stat-header">
									<h4><?php p($yearData['year']); ?></h4>
									<div class="yearly-stat-badge">
										<?php p($yearData['entry_count']); ?> <?php p($l->t('entries')); ?>
									</div>
								</div>
								<div class="yearly-stat-content">
									<div class="yearly-stat-item">
										<div class="stat-icon">
											<span data-lucide="clock" class="lucide-icon" aria-hidden="true"></span>
										</div>
										<div class="stat-details">
											<div class="stat-value"><?php p(number_format($yearData['total_hours'], 1)); ?>h</div>
											<div class="stat-label"><?php p($l->t('Total hours')); ?></div>
										</div>
									</div>
									<div class="yearly-stat-item">
										<div class="stat-icon">
											<span data-lucide="euro" class="lucide-icon" aria-hidden="true"></span>
										</div>
										<div class="stat-details">
											<div class="stat-value"><?php p($fmt ? $fmt->currency((float)$yearData['total_cost']) : $currencyCode . ' ' . number_format((float)$yearData['total_cost'], 2)); ?></div>
											<div class="stat-label"><?php p($l->t('Total cost')); ?></div>
										</div>
									</div>
								</div>

								<?php
								$hoursSharePct = $yearlyHoursSum > 0 ? ($yearData['total_hours'] / $yearlyHoursSum) * 100 : 0;
								$costSharePct = $yearlyCostSum > 0 ? ($yearData['total_cost'] / $yearlyCostSum) * 100 : 0;
								?>
								<div class="yearly-progress">
									<div class="yearly-progress-item">
										<div class="yearly-progress-label"><?php p($l->t('Hours share')); ?></div>
										<div class="yearly-progress-bar" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="<?php p(round($hoursSharePct, 1)); ?>" aria-label="<?php p($l->t('Hours share')); ?>">
											<div class="yearly-progress-fill" style="width: <?php p($hoursSharePct); ?>%"></div>
										</div>
										<div class="yearly-progress-percentage"><?php p(round($hoursSharePct, 1)); ?>%</div>
									</div>
									<div class="yearly-progress-item">
										<div class="yearly-progress-label"><?php p($l->t('Cost share')); ?></div>
										<div class="yearly-progress-bar" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="<?php p(round($costSharePct, 1)); ?>" aria-label="<?php p($l->t('Cost share')); ?>">
											<div class="yearly-progress-fill" style="width: <?php p($costSharePct); ?>%"></div>
										</div>
										<div class="yearly-progress-percentage"><?php p(round($costSharePct, 1)); ?>%</div>
									</div>
								</div>
							</div>
						<?php endforeach; ?>
					</div>
				</div>
			</section>
		<?php endif; ?>

		<!-- Project Type Analysis -->
		<?php if (!empty($_['projectTypeStats'])): ?>
			<section class="section project-type-stats-section pc-section" aria-labelledby="pc-customer-type-heading">
				<div class="section-header">
					<h3 id="pc-customer-type-heading"><i data-lucide="pie-chart" class="lucide-icon primary" aria-hidden="true"></i> <?php p($l->t('Project type analysis')); ?></h3>
					<p><?php p($l->t('Analyze productivity by project type to identify billable vs overhead work')); ?></p>
				</div>
				<div class="section-content">
					<?php
					$projectTypeStats = $_['projectTypeStats'];
					$typeAnalysisIdPrefix = 'pc-customer-type';
					include __DIR__ . '/parts/pc-project-type-years.php';
					unset($projectTypeStats, $typeAnalysisIdPrefix);
					?>
				</div>
			</section>
		<?php endif; ?>

		<!-- Main Content Grid -->
		<div class="content-grid">
			<!-- Customer Information -->
			<div class="section info-section pc-section" aria-labelledby="pc-customer-info-heading">
				<div class="section-header">
					<h3 id="pc-customer-info-heading"><i data-lucide="info" class="lucide-icon primary" aria-hidden="true"></i> <?php p($l->t('About this customer')); ?></h3>
					<p><?php p($l->t('Contact details and when this record was last changed.')); ?></p>
				</div>
				<div class="section-content">
					<div class="pc-entity-facts">
						<dl class="pc-entity-facts__list">
							<div class="pc-entity-facts__row">
								<dt><?php p($l->t('Customer name')); ?></dt>
								<dd><?php p($customer->getName()); ?></dd>
							</div>
							<?php if ($customer->getContactPerson()): ?>
							<div class="pc-entity-facts__row">
								<dt><?php p($l->t('Contact person')); ?></dt>
								<dd><?php p($customer->getContactPerson()); ?></dd>
							</div>
							<?php endif; ?>
							<?php if ($customer->getEmail()): ?>
							<div class="pc-entity-facts__row">
								<dt><?php p($l->t('Email')); ?></dt>
								<dd><a href="mailto:<?php p($customer->getEmail()); ?>"><?php p($customer->getEmail()); ?></a></dd>
							</div>
							<?php endif; ?>
							<?php if ($customer->getPhone()): ?>
							<div class="pc-entity-facts__row">
								<dt><?php p($l->t('Phone')); ?></dt>
								<dd><a href="tel:<?php p($customer->getPhone()); ?>"><?php p($customer->getPhone()); ?></a></dd>
							</div>
							<?php endif; ?>
							<div class="pc-entity-facts__row">
								<dt><?php p($l->t('Created')); ?></dt>
								<dd><?php p($customer->getCreatedAt()->format('d.m.Y H:i')); ?></dd>
							</div>
							<div class="pc-entity-facts__row">
								<dt><?php p($l->t('Last updated')); ?></dt>
								<dd><?php p($customer->getUpdatedAt()->format('d.m.Y H:i')); ?></dd>
							</div>
							<?php if ($customer->getAddress()): ?>
							<div class="pc-entity-facts__row pc-entity-facts__row--span">
								<dt><?php p($l->t('Address')); ?></dt>
								<dd><?php p($customer->getAddress()); ?></dd>
							</div>
							<?php endif; ?>
						</dl>
					</div>
				</div>
			</div>

			<?php
			$customerSettlement = is_array($_['customerSettlement'] ?? null) ? $_['customerSettlement'] : null;
			$settlementInfoByProject = is_array($_['settlementInfoByProject'] ?? null) ? $_['settlementInfoByProject'] : [];
			?>
			<?php if ($customerSettlement !== null): ?>
			<!-- Invoicing overview (derived from project counters — never hand-edited) -->
			<section class="section pc-section pc-invoicing-section" aria-labelledby="customer-invoicing-title">
				<div class="section-header">
					<h3 id="customer-invoicing-title">
						<span data-lucide="receipt" class="lucide-icon primary" aria-hidden="true"></span>
						<?php p($l->t('Invoicing overview')); ?>
					</h3>
					<p><?php p($l->t('How much work for this customer is still open or waiting to be paid.')); ?></p>
				</div>
				<div class="section-content">
					<div class="pc-invoicing-summary">
						<div class="pc-invoicing-summary__chip">
							<?php
							$chipKind = 'posture';
							$chipValue = (string)($customerSettlement['posture'] ?? 'n_a');
							include __DIR__ . '/parts/settlement-chip.php';
							?>
						</div>
						<?php
						$progress = is_array($customerSettlement['progress'] ?? null) ? $customerSettlement['progress'] : [];
						$progressVariant = 'full';
						$progressId = 'pc-customer-stl-progress';
						include __DIR__ . '/parts/settlement-progress.php';
						?>
						<?php if ((float)($customerSettlement['outstanding_hours'] ?? 0) > 0): ?>
							<p class="pc-invoicing-summary__outstanding">
								<?php p($l->t('Not yet paid: %1$s h · %2$s', [
									number_format((float)$customerSettlement['outstanding_hours'], 2),
									$fmt ? $fmt->currency((float)($customerSettlement['outstanding_amount'] ?? 0)) : $currencyCode . ' ' . number_format((float)($customerSettlement['outstanding_amount'] ?? 0), 2),
								])); ?>
							</p>
						<?php else: ?>
							<p class="pc-invoicing-summary__empty">
								<?php p($l->t('Nothing outstanding — all chargeable hours on this customer’s projects are paid, or there are no chargeable hours yet.')); ?>
							</p>
						<?php endif; ?>
					</div>
				</div>
			</section>
			<?php endif; ?>

			<!-- Associated Projects -->
			<div class="section projects-section pc-section pc-list-panel" aria-labelledby="pc-customer-projects-heading">
				<div class="section-header">
					<h3 id="pc-customer-projects-heading"><i data-lucide="folder" class="lucide-icon primary" aria-hidden="true"></i> <?php p($l->t('Associated Projects')); ?></h3>
					<p><?php p($l->t('Projects for this customer')); ?></p>
					<?php if ($canCreateProject): ?>
					<div class="section-header-actions">
						<a href="<?php p($urlGenerator->linkToRoute('projectcheck.project.create', ['customer_id' => $customer->getId()])); ?>"
							class="button primary">
							<span data-lucide="plus" class="lucide-icon" aria-hidden="true"></span>
							<?php p($l->t('Create New Project')); ?>
						</a>
					</div>
					<?php endif; ?>
				</div>
				<?php if (empty($_['projects'])): ?>
					<div class="section-content">
						<?php
						$iconLucide = 'folder';
						$title = $l->t('No projects found');
						$description = $l->t('This customer doesn\'t have any projects yet.');
						if ($canCreateProject) {
							$ctaHref = $urlGenerator->linkToRoute('projectcheck.project.create', ['customer_id' => $customer->getId()]);
							$ctaLabel = $l->t('Create First Project');
						}
						include __DIR__ . '/parts/pc-empty-state.php';
						unset($iconLucide, $title, $description, $ctaHref, $ctaLabel, $hint, $ctaTag, $ctaFor, $ctaIconLucide);
						?>
					</div>
				<?php else: ?>
						<?php
						$colName = $l->t('Name');
						$colType = $l->t('Type');
						$colStatus = $l->t('Status');
						$colBudget = $l->t('Budget');
						$colProgress = $l->t('Progress');
						$colInvoicing = $l->t('Settlement');
						$colActions = $l->t('Actions');
						?>
						<div class="pc-list-table-wrap pc-customer-projects-table-wrap" tabindex="0" role="region" aria-label="<?php p($l->t('Associated Projects')); ?>">
							<table class="grid projects-table pc-data-table pc-customer-projects-table pc-table--responsive">
								<caption class="pc-sr-only"><?php p($l->t('Projects for this customer')); ?></caption>
								<thead>
									<tr>
										<th scope="col"><?php p($colName); ?></th>
										<th scope="col"><?php p($colType); ?></th>
										<th scope="col"><?php p($colStatus); ?></th>
										<th scope="col"><?php p($colBudget); ?></th>
										<th scope="col"><?php p($colProgress); ?></th>
										<th scope="col" class="col-invoicing"><?php p($colInvoicing); ?></th>
										<th scope="col" class="col-actions"><?php p($colActions); ?></th>
									</tr>
								</thead>
								<tbody>
									<?php foreach ($_['projects'] as $projectData): ?>
										<?php
										$project = $projectData['project'] ?? $projectData;
										$budgetInfo = $projectData['budgetInfo'] ?? null;
										$canEditRow = !empty($projectData['canEdit']);
										$projectSettlement = $settlementInfoByProject[(int)$project->getId()] ?? null;
										$showUrl = $urlGenerator->linkToRoute('projectcheck.project.show', ['id' => $project->getId()]);
										$editUrl = $urlGenerator->linkToRoute('projectcheck.project.edit', ['id' => $project->getId()]);
										$projectType = strtolower((string)$project->getProjectType());
										$displayName = $project->getProjectTypeDisplayName();
										$warningLevel = is_array($budgetInfo) ? (string)($budgetInfo['warning_level'] ?? 'none') : 'none';
										$consumption = is_array($budgetInfo) ? (float)($budgetInfo['consumption_percentage'] ?? 0) : 0.0;
										?>
										<tr class="project-row<?php if ($warningLevel !== '' && $warningLevel !== 'none'): ?> budget-status-<?php p($warningLevel); ?><?php endif; ?>"
											data-project-id="<?php p($project->getId()); ?>">
											<th scope="row" class="project-name-cell" data-label="<?php p($colName); ?>">
												<div class="project-name-content">
													<a href="<?php p($showUrl); ?>" class="project-title"><?php p($project->getName()); ?></a>
													<div class="project-badges">
														<?php $priorityValue = trim((string)($project->getPriority() ?? '')); ?>
														<span class="priority-badge priority-<?php p($priorityValue !== '' ? strtolower($priorityValue) : 'none'); ?>">
															<?php p($priorityValue !== '' ? $l->t($priorityValue) : $l->t('Not set')); ?>
														</span>
														<?php if ($consumption >= 100): ?>
															<span class="budget-warning-badge critical" title="<?php p($l->t('Budget Exceeded')); ?>">
																<span data-lucide="alert-triangle" class="lucide-icon" aria-hidden="true"></span>
																<?php p($l->t('Over Budget')); ?>
															</span>
														<?php elseif ($warningLevel === 'critical'): ?>
															<span class="budget-warning-badge critical" title="<?php p($l->t('Budget Critical')); ?>">
																<span data-lucide="alert-triangle" class="lucide-icon" aria-hidden="true"></span>
																<?php p($l->t('Critical')); ?>
															</span>
														<?php elseif ($warningLevel === 'warning'): ?>
															<span class="budget-warning-badge warning" title="<?php p($l->t('Budget Warning')); ?>">
																<span data-lucide="alert-triangle" class="lucide-icon" aria-hidden="true"></span>
																<?php p($l->t('Warning')); ?>
															</span>
														<?php endif; ?>
													</div>
												</div>
											</th>
											<td data-label="<?php p($colType); ?>" class="type-cell">
												<?php
												$showLabel = false;
												include __DIR__ . '/parts/project-type-chip.php';
												?>
											</td>
											<td data-label="<?php p($colStatus); ?>">
												<span class="status-badge status-<?php p(strtolower(str_replace(' ', '-', (string)$project->getStatus()))); ?>">
													<?php p($l->t((string)$project->getStatus())); ?>
												</span>
											</td>
											<td class="budget-cell" data-label="<?php p($colBudget); ?>">
												<?php if ($budgetInfo): ?>
													<div class="budget-info-compact">
														<div class="budget-main">
															<div class="budget-line">
																<span class="budget-label"><?php p($l->t('Total Budget:')); ?></span>
																<span class="budget-total"><?php p($fmt ? $fmt->currency((float)$budgetInfo['total_budget']) : $currencyCode . ' ' . number_format((float)$budgetInfo['total_budget'], 2)); ?></span>
															</div>
															<div class="budget-line">
																<span class="budget-label"><?php p($l->t('Used:')); ?></span>
																<span class="budget-used"><?php p($fmt ? $fmt->currency((float)$budgetInfo['used_budget']) : $currencyCode . ' ' . number_format((float)$budgetInfo['used_budget'], 2)); ?></span>
															</div>
															<div class="budget-line">
																<span class="budget-label"><?php p($l->t('Remaining:')); ?></span>
																<span class="budget-remaining <?php p($warningLevel); ?>">
																	<?php p($fmt ? $fmt->currency((float)$budgetInfo['remaining_budget']) : $currencyCode . ' ' . number_format((float)$budgetInfo['remaining_budget'], 2)); ?>
																</span>
															</div>
														</div>
														<div class="budget-secondary">
															<span class="budget-percentage <?php p($warningLevel); ?>">
																<?php p(round($consumption)); ?>% <?php p($l->t('used')); ?>
															</span>
														</div>
													</div>
												<?php else: ?>
													<div class="budget-info-compact">
														<div class="budget-main">
															<div class="budget-line">
																<span class="budget-label"><?php p($l->t('Total Budget:')); ?></span>
																<span class="budget-total"><?php p($fmt ? $fmt->currency((float)($project->getTotalBudget() ?? 0)) : $currencyCode . ' ' . number_format((float)($project->getTotalBudget() ?? 0), 2)); ?></span>
															</div>
														</div>
													</div>
												<?php endif; ?>
											</td>
											<td class="progress-cell" data-label="<?php p($colProgress); ?>">
												<?php include __DIR__ . '/parts/project-progress-cell.php'; ?>
											</td>
											<td class="col-invoicing" data-label="<?php p($colInvoicing); ?>">
												<?php if ($projectSettlement !== null): ?>
													<div class="pc-invoicing-cell">
														<?php
														$chipKind = 'posture';
														$chipValue = (string)($projectSettlement['posture'] ?? 'n_a');
														include __DIR__ . '/parts/settlement-chip.php';
														?>
														<?php
														$progress = is_array($projectSettlement['progress'] ?? null) ? $projectSettlement['progress'] : [];
														$progressVariant = 'compact';
														$progressId = 'pc-cust-proj-stl-' . (int)$project->getId();
														include __DIR__ . '/parts/settlement-progress.php';
														?>
														<?php if ((float)($projectSettlement['outstanding_hours'] ?? 0) > 0): ?>
															<span class="pc-invoicing-cell__outstanding">
																<?php p($l->t('Not yet paid: %1$s h · %2$s', [
																	number_format((float)$projectSettlement['outstanding_hours'], 2),
																	$fmt ? $fmt->currency((float)$projectSettlement['outstanding_amount']) : $currencyCode . ' ' . number_format((float)$projectSettlement['outstanding_amount'], 2),
																])); ?>
															</span>
														<?php endif; ?>
													</div>
												<?php else: ?>
													<span class="pc-muted">—</span>
												<?php endif; ?>
											</td>
											<td class="col-actions" data-label="<?php p($colActions); ?>">
												<div class="action-items" role="group" aria-label="<?php p($l->t('Project actions')); ?>">
													<a href="<?php p($showUrl); ?>"
														class="action-item action-item--view"
														title="<?php p($l->t('View project')); ?>"
														aria-label="<?php p($l->t('View project %s', [$project->getName()])); ?>">
														<span data-lucide="eye" class="lucide-icon" aria-hidden="true"></span>
													</a>
													<?php if ($canEditRow): ?>
													<a href="<?php p($editUrl); ?>"
														class="action-item action-item--edit"
														title="<?php p($l->t('Edit project')); ?>"
														aria-label="<?php p($l->t('Edit project %s', [$project->getName()])); ?>">
														<span data-lucide="edit" class="lucide-icon" aria-hidden="true"></span>
													</a>
													<?php endif; ?>
												</div>
											</td>
										</tr>
									<?php endforeach; ?>
								</tbody>
							</table>
						</div>
				<?php endif; ?>
			</div>
		</div>

<?php include __DIR__ . '/common/page-end.php'; ?>
