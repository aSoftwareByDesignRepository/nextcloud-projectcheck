<?php

/**
 * Project detail view template
 *
 * @copyright Copyright (c) 2024, Nextcloud GmbH
 * @license AGPL-3.0-or-later
 */

use OCP\Util;

Util::addScript('projectcheck', 'common/api');
Util::addScript('projectcheck', 'common/entity-picker');
Util::addScript('projectcheck', 'project-detail');
Util::addScript('projectcheck', 'project-detail-files');
if (($costRateMode ?? '') === 'project_member') {
	Util::addScript('projectcheck', 'project-detail-rates');
}
Util::addScript('projectcheck', 'projects');
Util::addStyle('projectcheck', 'projects');
Util::addStyle('projectcheck', 'project-detail');
Util::addStyle('projectcheck', 'budget-alerts');
Util::addStyle('projectcheck', 'navigation');
Util::addStyle('projectcheck', 'common/progress-bars');
// Required so empty-state and pc-section surface treatments are fully styled
// on this page (icon halo, lead text, CTA, focus rings). Other pages already
// pull this in; project-detail historically did not, which left empty states
// visually flat.
Util::addStyle('projectcheck', 'common/accessibility');
Util::addStyle('projectcheck', 'common/filters');
Util::addStyle('projectcheck', 'common/stats-panel');
Util::addStyle('projectcheck', 'common/list-table');
// Last: single-column detail stack (overrides legacy 2-col content-grid).
Util::addStyle('projectcheck', 'common/detail-layout');

if (!isset($project) || !($project instanceof \OCA\ProjectCheck\Db\Project)) {
	throw new Exception('Project not found');
}

$projectId = $project->getId();
$costRateMode = $_['costRateMode'] ?? $project->getCostRateMode();
$statusClass = 'status-' . strtolower(str_replace(' ', '-', (string)$project->getStatus()));
// Legacy rows can carry NULL priority — never feed '' into $l->t() (500s).
$priorityValue = trim((string)($project->getPriority() ?? ''));
$priorityClass = 'priority-' . strtolower($priorityValue !== '' ? $priorityValue : 'none');
$budgetConsumption = isset($budgetConsumption) ? $budgetConsumption : 0;
$warningLevel = isset($warningLevel) ? $warningLevel : 'none';
$allowedStatusTargets = $_['allowedStatusTargets'] ?? [];
$canAddTimeEntry = $_['canAddTimeEntry'] ?? $project->allowsTimeTracking();
$usingAdminTimeEntryOverride = !empty($_['usingAdminTimeEntryOverride']);
$addTeamMemberUrl = $_['addTeamMemberUrl'] ?? null;
$bulkAddSuccess = isset($_GET['bulk_add_success']) && (string)$_GET['bulk_add_success'] === '1';
$bulkAddAddedCount = isset($_GET['added_count']) ? max(0, (int)$_GET['added_count']) : 0;
$bulkAddSkippedCount = isset($_GET['skipped_count']) ? max(0, (int)$_GET['skipped_count']) : 0;
$uploadSuccessCount = isset($_GET['uploaded']) ? max(0, (int)$_GET['uploaded']) : 0;
$uploadSuccess = $uploadSuccessCount > 0;
$fmt = $_['fmt'] ?? null;
$currencyCode = isset($_['orgCurrency']) && is_string($_['orgCurrency']) ? strtoupper(trim($_['orgCurrency'])) : 'EUR';
if (preg_match('/^[A-Z]{3}$/', $currencyCode) !== 1) {
	$currencyCode = 'EUR';
}
$htmlLang = isset($_['htmlLang']) && is_string($_['htmlLang']) ? $_['htmlLang'] : 'en';

// Project-type chip for snapshot / facts (Lucide; label always present in text).
$projectTypeKey = strtolower((string)$project->getProjectType());
$projectTypeDisplayName = $project->getProjectTypeDisplayName();
?>

<?php include __DIR__ . '/common/navigation.php'; ?>

<?php
$pageId = 'project-detail';
$pageTitle = $project->getName();
$pageHelp = $l->t('Status, customer, and time tracking in one place.');
$includeScopeStrip = true;
ob_start(); ?>
                        <?php if (!empty($pricingModeLabel)): ?>
                            <p
                                class="pc-scope-strip__badge"
                                role="status"
                                data-cost-rate-mode="<?php p((string)($costRateMode ?? '')); ?>"
                                data-testid="pc-pricing-mode">
                                <span class="pc-pricing-badge-label"><?php p($l->t('How hours are priced:')); ?></span>
                                <strong><?php p($pricingModeLabel); ?></strong>
                            </p>
                        <?php endif; ?>
                        <div class="project-meta">
                            <div class="meta-item">
                                <span data-lucide="building-2" class="lucide-icon" aria-hidden="true"></span>
                                <?php if ($customerName && $project->getCustomerId()): ?>
                                    <a href="<?php p($urlGenerator->linkToRoute('projectcheck.customer.show', ['id' => $project->getCustomerId()])); ?>" class="customer-link">
                                        <?php p($customerName); ?>
                                    </a>
                                <?php else: ?>
                                    <span><?php p($l->t('Customer #%s', [$project->getCustomerId()])); ?></span>
                                <?php endif; ?>
                            </div>
                            <div class="meta-item">
                                <span data-lucide="calendar" class="lucide-icon" aria-hidden="true"></span>
                                <span><?php p($project->getCreatedAt() ? $project->getCreatedAt()->format('d.m.Y H:i') : $l->t('Unknown')); ?></span>
                            </div>
                        </div>
<?php
$pageHeaderMetaHtml = ob_get_clean();
ob_start(); ?>
                    <?php if (!empty($canChangeStatus) && $canChangeStatus && $allowedStatusTargets !== []): ?>
                        <button type="button" class="button secondary" id="open-status-modal-btn">
                            <span data-lucide="refresh-cw" class="lucide-icon" aria-hidden="true"></span>
                            <?php p($l->t('Change status')); ?>
                        </button>
                    <?php endif; ?>
                    <?php if (!empty($canEdit) && $canEdit): ?>
                        <a href="<?php p($urlGenerator->linkToRoute('projectcheck.project.edit', ['id' => $projectId])); ?>" class="button primary">
                            <span data-lucide="edit" class="lucide-icon" aria-hidden="true"></span>
                            <?php p($l->t('Edit project')); ?>
                        </a>
                    <?php endif; ?>
<?php
$pageHeaderActionsHtml = ob_get_clean();
$pageHeaderActionsLabel = $l->t('Project actions');
include __DIR__ . '/common/page-start.php';
?>
        <!-- Breadcrumb Navigation -->
        <div class="breadcrumb-container">
            <nav class="breadcrumb" aria-label="<?php p($l->t('Breadcrumb')); ?>">
                <ol>
                    <li><a href="<?php p($urlGenerator->linkToRoute('projectcheck.project.index')); ?>"><?php p($l->t('Projects')); ?></a></li>
                    <li aria-current="page"><?php p($project->getName()); ?></li>
                </ol>
            </nav>
        </div>

        <?php if ($project->isArchived()): ?>
            <div class="project-detail__notice project-detail__notice--archived" role="status" aria-live="polite">
                <span data-lucide="pause" class="lucide-icon" aria-hidden="true"></span>
                <p><?php p($l->t('This project is archived. It is read-only. To log time or edit details, reactivate it to Active or On Hold using "Change status".')); ?></p>
            </div>
        <?php endif; ?>

        <?php if (!empty($showCreatedBanner)): ?>
            <div class="notice notice-success pc-created-banner" role="status" aria-live="polite">
                <p><?php p($l->t('Project created. Next: add your team so people can log time.')); ?></p>
                <a class="button secondary" href="#team-section"><?php p($l->t('Go to team')); ?></a>
            </div>
        <?php endif; ?>

        <?php if (!empty($showCreatedFilesPartialBanner)): ?>
            <div class="notice notice-warning pc-created-banner" role="status" aria-live="polite">
                <p><?php p($l->t('Project created. Next: add your team so people can log time.')); ?></p>
                <?php if (!empty($createdFilesPartialText)): ?>
                    <p><?php p($createdFilesPartialText); ?></p>
                <?php else: ?>
                    <p><?php p($l->t('Project was created, but one or more files could not be uploaded. You can add files from the project page.')); ?></p>
                <?php endif; ?>
                <a class="button secondary" href="#team-section"><?php p($l->t('Go to team')); ?></a>
            </div>
        <?php endif; ?>

        <?php if ($bulkAddSuccess): ?>
            <?php if ($bulkAddAddedCount === 0 && $bulkAddSkippedCount > 0): ?>
                <div class="notice notice-warning" role="status" aria-live="polite" aria-atomic="true">
                    <span data-lucide="alert-circle" class="lucide-icon" aria-hidden="true"></span>
                    <span><?php p($l->t('No users were added — %d were skipped (already members or disabled).', [$bulkAddSkippedCount])); ?></span>
                </div>
            <?php else: ?>
                <div class="notice notice-success" role="status" aria-live="polite" aria-atomic="true">
                    <span data-lucide="circle-check" class="lucide-icon" aria-hidden="true"></span>
                    <span><?php p($l->t('Added %d users to the project', [$bulkAddAddedCount])); ?><?php if ($bulkAddSkippedCount > 0): ?> <?php p($l->t('%d skipped (already members or disabled).', [$bulkAddSkippedCount])); ?><?php endif; ?></span>
                </div>
            <?php endif; ?>
        <?php endif; ?>

        <?php if ($uploadSuccess): ?>
            <div class="notice notice-success" role="status" aria-live="polite" aria-atomic="true">
                <span data-lucide="circle-check" class="lucide-icon" aria-hidden="true"></span>
                <span><?php p($l->n('Uploaded %n file.', 'Uploaded %n files.', $uploadSuccessCount)); ?></span>
            </div>
        <?php endif; ?>

        <!-- Budget Alerts -->
        <?php if (isset($budgetInfo['alerts']) && !empty($budgetInfo['alerts'])): ?>
            <div class="section budget-alerts-section">
                <?php foreach ($budgetInfo['alerts'] as $alert): ?>
                    <div class="alert alert-<?php p($alert['level']); ?>" role="<?php p($alert['level'] === 'critical' ? 'alert' : 'status'); ?>">
                        <div class="alert-icon" aria-hidden="true">
                            <?php if ($alert['level'] === 'critical'): ?>
                                <span data-lucide="alert-circle" class="lucide-icon"></span>
                            <?php else: ?>
                                <span data-lucide="alert-triangle" class="lucide-icon"></span>
                            <?php endif; ?>
                        </div>
                        <div class="alert-content">
                            <div class="alert-title"><?php p($alert['title']); ?></div>
                            <div class="alert-message"><?php p($alert['message']); ?></div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <!-- Project Statistics -->
        <section class="section stats-section pc-stats-panel pc-section" aria-labelledby="pc-project-key-figures">
            <div class="section-header">
                <h3 id="pc-project-key-figures"><i data-lucide="bar-chart-3" class="lucide-icon primary" aria-hidden="true"></i> <?php p($l->t('Key figures')); ?></h3>
                <p><?php p($l->t('Project status at a glance')); ?></p>
            </div>
            <div class="section-content">
            <div class="stats-container">
                <div class="stat-card">
                    <div class="stat-icon">
                        <span data-lucide="clock" class="lucide-icon"></span>
                    </div>
                    <div class="stat-content">
                        <div class="stat-number"><?php p($totalHours ?? 0); ?>h</div>
                        <div class="stat-label"><?php p($l->t('Total hours')); ?></div>
                        <div class="stat-sub stat-sub--capacity">
                            <?php $compact = true; $compactSilent = true; include __DIR__ . '/parts/capacity-hours-display.php'; unset($compact, $compactSilent); ?>
                        </div>
                    </div>
                </div>
                <div class="stat-card">
                    <div class="stat-icon">
                        <span data-lucide="euro" class="lucide-icon"></span>
                    </div>
                    <div class="stat-content">
                        <div class="stat-number"><?php p($fmt ? $fmt->currency((float)($budgetInfo['used_budget'] ?? $budgetConsumption)) : $currencyCode . ' ' . number_format((float)($budgetInfo['used_budget'] ?? $budgetConsumption), 2)); ?></div>
                        <div class="stat-label"><?php p($l->t('Budget used')); ?></div>
                        <?php if (isset($budgetInfo['total_budget']) && $budgetInfo['total_budget'] > 0): ?>
                            <div class="stat-sub">
                                <?php include __DIR__ . '/parts/budget-remaining-line.php'; ?>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
                <div class="stat-card">
                    <div class="stat-icon">
                        <span data-lucide="calendar" class="lucide-icon"></span>
                    </div>
                    <div class="stat-content">
                        <div class="stat-number"><?php p($timeEntriesCount ?? 0); ?></div>
                        <div class="stat-label"><?php p($l->t('Time entries')); ?></div>
                    </div>
                </div>
                <div class="stat-card">
                    <div class="stat-icon">
                        <span data-lucide="user" class="lucide-icon"></span>
                    </div>
                    <div class="stat-content">
                        <div class="stat-number"><?php p($teamMembersCount ?? 1); ?></div>
                        <div class="stat-label"><?php p($l->t('Team members')); ?></div>
                    </div>
                </div>
            </div>
            </div>
        </section>

        <!-- Yearly Statistics -->
        <?php if (!empty($yearlyStats)): ?>
            <details class="pc-advanced-details section yearly-stats-section pc-section" id="pc-yearly-stats">
                <summary class="pc-advanced-details__summary" id="pc-yearly-heading">
                    <?php p($l->t('Year by year')); ?>
                </summary>
                <div class="pc-advanced-details__body">
                    <p class="pc-section-intro"><?php p($l->t('Hours and costs grouped by calendar year.')); ?></p>
                    <div class="yearly-stats-container">
                        <?php
                        // Local totals only — do not shadow page-level $totalHours from key figures.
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
            </details>
        <?php endif; ?>

        <!-- Main content: single-column stack (common/detail-layout.css) -->
        <div class="content-grid">
            <div class="section info-section pc-section" aria-labelledby="pc-about-heading">
                <div class="section-header">
                    <h3 id="pc-about-heading"><i data-lucide="info" class="lucide-icon primary" aria-hidden="true"></i> <?php p($l->t('About this project')); ?></h3>
                    <p><?php p($l->t('Status, customer, and who created it — at a glance.')); ?></p>
                </div>
                <div class="section-content">
                    <?php
                    $shortDescription = trim((string)($project->getShortDescription() ?? ''));
                    $detailedDescription = trim((string)($project->getDetailedDescription() ?? ''));
                    ?>
                    <div class="pc-entity-facts">
                        <div class="pc-entity-facts__chips" role="list" aria-label="<?php p($l->t('Project status')); ?>">
                            <div class="pc-entity-facts__chip" role="listitem">
                                <span class="pc-entity-facts__chip-label"><?php p($l->t('Status')); ?></span>
                                <span class="status-badge <?php p($statusClass); ?>"><?php p($l->t((string)$project->getStatus())); ?></span>
                            </div>
                            <div class="pc-entity-facts__chip" role="listitem">
                                <span class="pc-entity-facts__chip-label"><?php p($l->t('Priority')); ?></span>
                                <span class="priority-badge <?php p($priorityClass); ?>"><?php p($priorityValue !== '' ? $l->t($priorityValue) : $l->t('Not set')); ?></span>
                            </div>
                            <div class="pc-entity-facts__chip" role="listitem">
                                <span class="pc-entity-facts__chip-label"><?php p($l->t('Project type')); ?></span>
                                <span class="pc-entity-facts__type">
                                    <?php
                                    $projectType = $projectTypeKey;
                                    $displayName = $projectTypeDisplayName;
                                    $showLabel = true;
                                    include __DIR__ . '/parts/project-type-chip.php';
                                    ?>
                                </span>
                            </div>
                        </div>

                        <dl class="pc-entity-facts__list">
                            <div class="pc-entity-facts__row">
                                <dt><?php p($l->t('Customer')); ?></dt>
                                <dd>
                                    <?php if ($customerName && $project->getCustomerId()): ?>
                                        <a href="<?php p($urlGenerator->linkToRoute('projectcheck.customer.show', ['id' => $project->getCustomerId()])); ?>" class="customer-link"><?php p($customerName); ?></a>
                                    <?php else: ?>
                                        <?php p($l->t('Customer #%s', [$project->getCustomerId()])); ?>
                                    <?php endif; ?>
                                </dd>
                            </div>
                            <div class="pc-entity-facts__row">
                                <dt><?php p($l->t('Created by')); ?></dt>
                                <dd><?php p($createdBy ?? $l->t('Unknown')); ?></dd>
                            </div>
                            <div class="pc-entity-facts__row">
                                <dt><?php p($l->t('Created')); ?></dt>
                                <dd><?php p($project->getCreatedAt() ? $project->getCreatedAt()->format('d.m.Y H:i') : $l->t('Unknown')); ?></dd>
                            </div>
                            <div class="pc-entity-facts__row">
                                <dt><?php p($l->t('Last updated')); ?></dt>
                                <dd><?php p($project->getUpdatedAt() ? $project->getUpdatedAt()->format('d.m.Y H:i') : $l->t('Unknown')); ?></dd>
                            </div>
                        </dl>

                        <?php if ($shortDescription !== ''): ?>
                            <div class="pc-entity-facts__prose">
                                <h4><?php p($l->t('Short description')); ?></h4>
                                <p><?php p($shortDescription); ?></p>
                            </div>
                        <?php endif; ?>
                        <?php if ($detailedDescription !== ''): ?>
                            <div class="pc-entity-facts__prose">
                                <h4><?php p($l->t('Detailed description')); ?></h4>
                                <p><?php p($detailedDescription); ?></p>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <!-- Invoicing (settlement read model — feature spec §12.3) -->
            <?php
            $settlementInfo = is_array($_['settlementInfo'] ?? null) ? $_['settlementInfo'] : null;
            ?>
            <?php if ($settlementInfo !== null): ?>
            <?php
            $stlCounters = is_array($settlementInfo['counters'] ?? null) ? $settlementInfo['counters'] : [];
            $stlCanSettle = !empty($settlementInfo['can_settle']);
            $stlOutstandingHours = (float)($settlementInfo['outstanding_hours'] ?? 0);
            $stlOutstandingAmount = (float)($settlementInfo['outstanding_amount'] ?? 0);
            $stlPosture = (string)($settlementInfo['posture'] ?? 'n_a');
            $stlFmtHours = static fn (float $h): string => rtrim(rtrim(number_format($h, 2, '.', ''), '0'), '.') . 'h';
            $stlBuckets = [
                ['key' => 'open', 'label' => $l->t('Open'), 'hours' => (float)($stlCounters['open_hours'] ?? 0), 'amount' => (float)($stlCounters['open_amount'] ?? 0)],
                ['key' => 'invoiced', 'label' => $l->t('Invoiced'), 'hours' => (float)($stlCounters['invoiced_hours'] ?? 0), 'amount' => (float)($stlCounters['invoiced_amount'] ?? 0)],
                ['key' => 'paid', 'label' => $l->t('Paid'), 'hours' => (float)($stlCounters['paid_hours'] ?? 0), 'amount' => (float)($stlCounters['paid_amount'] ?? 0)],
                ['key' => 'excluded', 'label' => $l->t('Not billable'), 'hours' => (float)($stlCounters['excluded_hours'] ?? 0), 'amount' => null],
            ];
            ?>
            <div class="section pc-section pc-invoicing-section" id="invoicing-section" aria-labelledby="pc-invoicing-heading">
                <div class="section-header">
                    <h3 id="pc-invoicing-heading">
                        <span data-lucide="wallet" class="lucide-icon primary" aria-hidden="true"></span>
                        <?php p($l->t('Invoicing overview')); ?>
                    </h3>
                    <p><?php p($l->t('How much work on this project is still open or waiting to be paid.')); ?></p>
                </div>
                <div class="section-content">
                    <div class="pc-invoicing-summary">
                        <?php
                        $chipKind = 'posture';
                        $chipValue = $stlPosture;
                        include __DIR__ . '/parts/settlement-chip.php';
                        ?>
                        <?php
                        $progress = is_array($settlementInfo['progress'] ?? null) ? $settlementInfo['progress'] : [];
                        $progressVariant = 'full';
                        $progressId = 'pc-project-stl-progress';
                        include __DIR__ . '/parts/settlement-progress.php';
                        ?>
                        <ul class="pc-settle-strip__list pc-invoicing-buckets" role="list">
                            <?php foreach ($stlBuckets as $bucket): ?>
                                <li class="pc-settle-strip__item">
                                    <span class="pc-settle-strip__chip"><?php p($bucket['label']); ?></span>
                                    <span class="pc-settle-strip__hours"><?php p($stlFmtHours($bucket['hours'])); ?></span>
                                    <?php if ($bucket['amount'] !== null): ?>
                                        <span class="pc-settle-strip__amount"><?php p($fmt ? $fmt->currency($bucket['amount']) : $currencyCode . ' ' . number_format($bucket['amount'], 2)); ?></span>
                                    <?php endif; ?>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                        <p class="pc-invoicing-outstanding">
                            <strong><?php p($l->t('Not yet paid:')); ?></strong>
                            <?php p($stlFmtHours($stlOutstandingHours)); ?> ·
                            <?php p($fmt ? $fmt->currency($stlOutstandingAmount) : $currencyCode . ' ' . number_format($stlOutstandingAmount, 2)); ?>
                            <span class="pc-invoicing-outstanding__hint"><?php p($l->t('(open + invoiced hours still unpaid in ProjectCheck)')); ?></span>
                        </p>
                        <?php
                        $icUnpaid = is_array($_['invoicingCheckUnpaid'] ?? null) ? $_['invoicingCheckUnpaid'] : null;
                        if ($icUnpaid !== null && array_key_exists('remainingCents', $icUnpaid) && array_key_exists('unpaidInvoiceCount', $icUnpaid)):
                            $icCents = (int) $icUnpaid['remainingCents'];
                            $icCount = (int) $icUnpaid['unpaidInvoiceCount'];
                            $icOverdue = (int) ($icUnpaid['overdueCount'] ?? 0);
                            $icAmount = $icCents / 100;
                            $icAmountLabel = $fmt
                                ? $fmt->currency($icAmount)
                                : $currencyCode . ' ' . number_format($icAmount, 2);
                        ?>
                        <p class="pc-invoicing-ic-unpaid" data-testid="pc-ic-unpaid-strip" role="status"
                            aria-label="<?php p($l->t('Unpaid invoices in the invoicing app')); ?>">
                            <strong><?php p($l->t('Unpaid invoices (the invoicing app):')); ?></strong>
                            <?php if ($icCount === 0): ?>
                                <?php p($l->t('None open')); ?>
                            <?php else: ?>
                                <?php p($icAmountLabel); ?>
                                ·
                                <?php p($l->n('%n invoice', '%n invoices', $icCount)); ?>
                                <?php if ($icOverdue > 0): ?>
                                    · <span class="pc-invoicing-ic-unpaid__overdue"><?php p($l->n('%n overdue', '%n overdue', $icOverdue)); ?></span>
                                <?php endif; ?>
                                <span class="pc-invoicing-outstanding__hint"><?php p($l->t('Full remaining on invoices linked to this project (including shared multi-project invoices).')); ?></span>
                            <?php endif; ?>
                        </p>
                        <?php endif; ?>
                    </div>
                    <?php
                    // Only offer the settle step that actually has work — a
                    // button whose preview can only say "0 affected" is a
                    // dead end. Close-out always includes the invoice step,
                    // so with nothing open it duplicates "mark paid" and is
                    // only offered while open hours exist.
                    $stlOpenHours = (float)($stlCounters['open_hours'] ?? 0);
                    $stlInvoicedHours = (float)($stlCounters['invoiced_hours'] ?? 0);
                    $stlCanInvoice = $stlCanSettle && $stlOpenHours > 0;
                    $stlCanMarkPaid = $stlCanSettle && $stlInvoicedHours > 0;
                    $stlCanCloseOut = $stlCanInvoice;
                    $stlShowReviewLink = $stlOpenHours > 0 && !empty($_['settlementReviewUrl']);
                    $stlHasMoreOptions = $stlCanCloseOut
                        || !empty($_['invoicingCheckCreateUrl'])
                        || !empty($_['invoicingCheckReceivablesUrl']);
                    $stlHasSettleActions = $stlCanInvoice || $stlCanMarkPaid;
                    ?>
                    <?php if ($stlShowReviewLink || $stlHasSettleActions): ?>
                    <div class="pc-invoicing-actions">
                        <?php if ($stlShowReviewLink): ?>
                        <a class="button secondary" href="<?php p((string)$_['settlementReviewUrl']); ?>">
                            <span data-lucide="list" class="lucide-icon" aria-hidden="true"></span>
                            <?php p($l->t('Review open hours')); ?>
                        </a>
                        <?php endif; ?>
                        <?php if ($stlCanInvoice): ?>
                            <button type="button" class="button primary pc-project-settle-btn" data-settle-action="invoice_open"
                                aria-haspopup="dialog" aria-controls="projectSettleModal">
                                <span data-lucide="file-text" class="lucide-icon" aria-hidden="true"></span>
                                <?php p($l->t('Invoice all open…')); ?>
                            </button>
                        <?php endif; ?>
                        <?php if ($stlCanMarkPaid): ?>
                            <button type="button" class="button <?php p($stlCanInvoice ? 'secondary' : 'primary'); ?> pc-project-settle-btn" data-settle-action="mark_paid"
                                aria-haspopup="dialog" aria-controls="projectSettleModal">
                                <span data-lucide="circle-check" class="lucide-icon" aria-hidden="true"></span>
                                <?php p($l->t('Mark all invoiced as paid…')); ?>
                            </button>
                        <?php endif; ?>
                    </div>
                    <?php endif; ?>
                    <?php if ($stlHasMoreOptions): ?>
                    <details class="pc-advanced-details pc-invoicing-actions__more">
                        <summary class="pc-advanced-details__summary"><?php p($l->t('More options')); ?></summary>
                        <div class="pc-advanced-details__body">
                            <div class="pc-invoicing-actions">
                                <?php if ($stlCanCloseOut): ?>
                                    <button type="button" class="button secondary pc-project-settle-btn" data-settle-action="close_out"
                                        aria-haspopup="dialog" aria-controls="projectSettleModal">
                                        <span data-lucide="wallet" class="lucide-icon" aria-hidden="true"></span>
                                        <?php p($l->t('Close out (invoice, then mark paid)…')); ?>
                                    </button>
                                <?php endif; ?>
                                <?php if (!empty($_['invoicingCheckCreateUrl'])): ?>
                                    <a class="button secondary" href="<?php p((string)$_['invoicingCheckCreateUrl']); ?>">
                                        <span data-lucide="receipt" class="lucide-icon" aria-hidden="true"></span>
                                        <?php p($l->t('Create invoice (the invoicing app)')); ?>
                                    </a>
                                <?php endif; ?>
                                <?php if (!empty($_['invoicingCheckReceivablesUrl'])): ?>
                                    <a class="button secondary" href="<?php p((string)$_['invoicingCheckReceivablesUrl']); ?>">
                                        <span data-lucide="wallet" class="lucide-icon" aria-hidden="true"></span>
                                        <?php p($l->t('Open unpaid invoices (the invoicing app)')); ?>
                                    </a>
                                <?php endif; ?>
                            </div>
                        </div>
                    </details>
                    <?php endif; ?>
                    <?php if ($stlHasSettleActions): ?>
                        <p class="form-hint"><?php p($l->t('Each action shows how many hours are affected before anything changes. Close-out is two confirmations — open hours become invoiced, then invoiced hours become paid. There is no shortcut that skips invoiced.')); ?></p>
                    <?php endif; ?>
                </div>
            </div>
            <?php endif; ?>

            <div class="section projects-section pc-pd-span-full" aria-labelledby="pc-budget-heading">
            <div class="section-header">
                <h3 id="pc-budget-heading"><i data-lucide="wallet" class="lucide-icon primary" aria-hidden="true"></i> <?php p($l->t('Budget & timeline')); ?></h3>
                <p><?php p($l->t('Dates, budget, and progress for this project.')); ?></p>
            </div>
            <div class="section-content">
                <div class="info-grid pc-pd-budget-meta">
                    <div class="info-item">
                        <label><?php p($l->t('Timeline')); ?></label>
                        <span>
                            <?php if ($project->getStartDate() && $project->getEndDate()): ?>
                                <?php p($project->getStartDate()->format('d.m.Y')); ?> – <?php p($project->getEndDate()->format('d.m.Y')); ?>
                            <?php else: ?>
                                <?php p($l->t('Not set')); ?>
                            <?php endif; ?>
                        </span>
                    </div>
                    <div class="info-item">
                        <label><?php p($l->t('Budget')); ?></label>
                        <span><?php p($fmt ? $fmt->currency((float)($project->getTotalBudget() ?? 0)) : $currencyCode . ' ' . number_format((float)($project->getTotalBudget() ?? 0), 2)); ?></span>
                    </div>
                    <div class="info-item">
                        <label><?php p($l->t('Progress')); ?></label>
                        <span><?php p($projectProgress ?? 0); ?>%</span>
                    </div>
                    <div class="info-item">
                        <label><?php p($l->t('Consumed')); ?></label>
                        <span><?php p($fmt ? $fmt->currency((float)$budgetConsumption) : $currencyCode . ' ' . number_format((float)$budgetConsumption, 2)); ?></span>
                    </div>
                    <div class="info-item">
                        <label><?php p($l->t('Start date')); ?></label>
                        <span><?php p($project->getStartDate() ? $project->getStartDate()->format('d.m.Y') : $l->t('Not set')); ?></span>
                    </div>
                    <div class="info-item">
                        <label><?php p($l->t('End date')); ?></label>
                        <span><?php p($project->getEndDate() ? $project->getEndDate()->format('d.m.Y') : $l->t('Not set')); ?></span>
                    </div>
                    <div class="info-item">
                        <label><?php p($l->t('Duration')); ?></label>
                        <span><?php
                            if ($project->getStartDate() && $project->getEndDate()) {
                                $diff = $project->getStartDate()->diff($project->getEndDate());
                                p($l->t('%d days', [$diff->days]));
                            } else {
                                p($l->t('Not set'));
                            }
                        ?></span>
                    </div>
                    <?php
                    $capacityRate = (float) ($project->getHourlyRate() ?? 0);
                    $showRateRow = $capacityRate > 0 || ($costRateMode ?? '') === \OCA\ProjectCheck\Util\CostRateMode::PROJECT;
                    ?>
                    <?php if ($showRateRow): ?>
                    <div class="info-item">
                        <label>
                            <?php
                            if (($costRateMode ?? '') === \OCA\ProjectCheck\Util\CostRateMode::PROJECT) {
                                p($l->t('Project hourly rate'));
                            } else {
                                p($l->t('Planning hourly rate (estimate)'));
                            }
                            ?>
                        </label>
                        <span><?php p($fmt ? $fmt->currency($capacityRate) : $currencyCode . ' ' . number_format($capacityRate, 2)); ?><?php p($l->t('/hour')); ?></span>
                    </div>
                    <?php endif; ?>
                </div>

                <div class="budget-progress-section pc-pd-budget-progress">
                    <div class="progress-header">
                        <h4><?php p($l->t('Budget usage')); ?></h4>
                        <div class="progress-stats">
                            <?php if (isset($budgetInfo['consumption_percentage'])): ?>
                                <span class="budget-percentage budget-<?php p($budgetInfo['warning_level']); ?>">
                                    <?php p($l->t('%s%% used', [number_format((float)$budgetInfo['consumption_percentage'], 1, '.', '')])); ?>
                                </span>
                                <span class="budget-remaining"><?php include __DIR__ . '/parts/budget-remaining-line.php'; ?></span>
                            <?php else: ?>
                                <span class="budget-percentage"><?php p($l->t('%s%% used', [number_format((float)round(($budgetConsumption / max(1, $project->getTotalBudget() ?? 1)) * 100, 1), 1, '.', '')])); ?></span>
                                <span class="budget-remaining"><?php p($l->t('%s remaining', [($fmt ? $fmt->currency((float)(($project->getTotalBudget() ?? 0) - $budgetConsumption)) : $currencyCode . ' ' . number_format((float)(($project->getTotalBudget() ?? 0) - $budgetConsumption), 2))])); ?></span>
                            <?php endif; ?>
                        </div>
                    </div>
                    <div class="budget-progress" role="progressbar"
                        aria-valuemin="0"
                        aria-valuemax="100"
                        aria-valuenow="<?php p(isset($budgetInfo['consumption_percentage']) ? (float)min(100, $budgetInfo['consumption_percentage']) : (float)min(100, ($budgetConsumption / max(1, $project->getTotalBudget() ?? 1)) * 100)); ?>"
                        aria-label="<?php p($l->t('Budget usage')); ?>">
                        <?php if (isset($budgetInfo['consumption_percentage'])): ?>
                            <div class="budget-progress-fill budget-<?php p($budgetInfo['warning_level']); ?>"
                                data-width="<?php p(min(100, $budgetInfo['consumption_percentage'])); ?>"></div>
                        <?php else: ?>
                            <div class="budget-progress-fill <?php echo $warningLevel; ?>"
                                data-width="<?php p(min(100, ($budgetConsumption / max(1, $project->getTotalBudget() ?? 1)) * 100)); ?>"></div>
                        <?php endif; ?>
                    </div>
                    <div class="budget-breakdown">
                        <div class="breakdown-item">
                            <span class="breakdown-label"><?php p($l->t('Total budget')); ?></span>
                            <span class="breakdown-value"><?php p($fmt ? $fmt->currency((float)($budgetInfo['total_budget'] ?? $project->getTotalBudget() ?? 0)) : $currencyCode . ' ' . number_format((float)($budgetInfo['total_budget'] ?? $project->getTotalBudget() ?? 0), 2)); ?></span>
                        </div>
                        <div class="breakdown-item">
                            <span class="breakdown-label"><?php p($l->t('Used')); ?></span>
                            <span class="breakdown-value consumed"><?php p($fmt ? $fmt->currency((float)($budgetInfo['used_budget'] ?? $budgetConsumption)) : $currencyCode . ' ' . number_format((float)($budgetInfo['used_budget'] ?? $budgetConsumption), 2)); ?></span>
                        </div>
                        <div class="breakdown-item">
                            <span class="breakdown-label"><?php p(!empty($budgetInfo['is_over_budget']) ? $l->t('Over budget') : $l->t('Remaining')); ?></span>
                            <span class="breakdown-value remaining<?php echo !empty($budgetInfo['is_over_budget']) ? ' over-budget' : ''; ?>">
                                <?php
                                if (!empty($budgetInfo['is_over_budget']) && !empty($budgetInfo['over_budget_amount'])) {
                                    p($fmt ? $fmt->currency((float)$budgetInfo['over_budget_amount']) : $currencyCode . ' ' . number_format((float)$budgetInfo['over_budget_amount'], 2));
                                } else {
                                    p($fmt ? $fmt->currency((float)($budgetInfo['remaining_budget'] ?? (($project->getTotalBudget() ?? 0) - $budgetConsumption))) : $currencyCode . ' ' . number_format((float)($budgetInfo['remaining_budget'] ?? (($project->getTotalBudget() ?? 0) - $budgetConsumption)), 2));
                                }
                                ?>
                            </span>
                        </div>
                        <div class="breakdown-item breakdown-item--capacity">
                            <span class="breakdown-label"><?php p($l->t('Hours (estimate)')); ?></span>
                            <span class="breakdown-value breakdown-value--block">
                                <?php include __DIR__ . '/parts/capacity-hours-display.php'; ?>
                            </span>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        </div>

        <!-- Project Files -->
        <?php
        $hasProjectFiles = !empty($projectFiles);
        $fileLimitBytes = \OCA\ProjectCheck\Service\ProjectFileService::MAX_FILE_SIZE_BYTES;
        $fileLimitLabel = Util::humanFileSize($fileLimitBytes);
        $maxFiles = \OCA\ProjectCheck\Service\ProjectFileService::MAX_FILES_PER_UPLOAD;
        $filesHeadingId = 'pc-files-heading';
        ?>
        <div class="section pc-section pc-files-section" id="files-section" aria-labelledby="<?php p($filesHeadingId); ?>">
            <div class="section-header">
                <h3 id="<?php p($filesHeadingId); ?>">
                    <i data-lucide="folder" class="lucide-icon primary" aria-hidden="true"></i>
                    <?php p($l->t('Project files')); ?>
                </h3>
                <p><?php p($l->t('Keep contracts, briefs, and other documents together with the project.')); ?></p>
                <?php if ($canManageFiles && $hasProjectFiles): ?>
                    <div class="section-header-actions">
                        <label class="button secondary pc-section__primary-action" for="project_files_upload">
                            <span data-lucide="upload-cloud" class="lucide-icon" aria-hidden="true"></span>
                            <span class="pc-section__primary-action-label"><?php p($l->t('Add files')); ?></span>
                        </label>
                    </div>
                <?php endif; ?>
            </div>
            <div class="section-content pc-files-section__content">
                <?php if ($canManageFiles): ?>
                    <form id="project-file-upload-form"
                        class="pc-file-upload-form"
                        action="<?php p($urlGenerator->linkToRoute('projectcheck.project_file.upload', ['projectId' => $projectId])); ?>"
                        method="POST"
                        enctype="multipart/form-data">
                        <input type="hidden" name="requesttoken" value="<?php p($_['requesttoken']); ?>">
                        <label class="pc-sr-only" for="project_files_upload"><?php p($l->t('Choose project files to upload')); ?></label>
                        <input type="file"
                            id="project_files_upload"
                            name="project_files[]"
                            aria-describedby="pc-files-upload-hint"
                            class="pc-file-input"
                            data-file-input-styled="custom"
                            multiple
                            required>
                    </form>
                <?php endif; ?>

                <?php if ($hasProjectFiles): ?>
                    <?php if ($canManageFiles): ?>
                        <div class="pc-file-dropzone pc-file-dropzone--compact"
                            id="project-files-dropzone"
                            tabindex="0"
                            role="button"
                            aria-controls="project_files_upload"
                            aria-describedby="pc-files-upload-hint"
                            aria-label="<?php p($l->t('Add more files: drag and drop here, or press Enter to choose files.')); ?>">
                            <span data-lucide="upload-cloud" class="lucide-icon pc-file-dropzone__icon" aria-hidden="true"></span>
                            <span class="pc-file-dropzone__text">
                                <strong class="pc-file-dropzone__title"><?php p($l->t('Drop files to upload')); ?></strong>
                                <span class="pc-file-dropzone__hint" id="pc-files-upload-hint">
                                    <?php p($l->t('Up to %1$d files, %2$s each.', [$maxFiles, $fileLimitLabel])); ?>
                                </span>
                            </span>
                        </div>
                    <?php endif; ?>
                    <ul class="project-files-list" aria-label="<?php p($l->t('Project files')); ?>">
                        <?php foreach ($projectFiles as $file): ?>
                            <li class="project-file-row" data-file-id="<?php p($file->getId()); ?>">
                                <div class="file-info">
                                    <span data-lucide="file-text" class="lucide-icon" aria-hidden="true"></span>
                                    <div class="file-meta">
                                        <a class="file-name"
                                            href="<?php p($urlGenerator->linkToRoute('projectcheck.project_file.download', ['projectId' => $projectId, 'fileId' => $file->getId()])); ?>"
                                            target="_blank" rel="noreferrer noopener">
                                            <?php p($file->getDisplayName()); ?><span class="pc-sr-only"><?php p($l->t('(opens in a new tab)')); ?></span>
                                        </a>
                                        <div class="file-details">
                                            <span><?php p($l->t('Uploaded by %s', [$file->getUploadedBy()])); ?></span>
                                            <span aria-hidden="true">•</span>
                                            <span><?php p($file->getCreatedAt() ? $file->getCreatedAt()->format('d.m.Y H:i') : ''); ?></span>
                                            <span aria-hidden="true">•</span>
                                            <span><?php p(Util::humanFileSize($file->getSize())); ?></span>
                                        </div>
                                    </div>
                                </div>
                                <div class="file-actions">
                                    <a class="button secondary"
                                        href="<?php p($urlGenerator->linkToRoute('projectcheck.project_file.download', ['projectId' => $projectId, 'fileId' => $file->getId()])); ?>"
                                        target="_blank" rel="noreferrer noopener"
                                        aria-label="<?php p($l->t('Download %s', [$file->getDisplayName()])); ?>">
                                        <span data-lucide="download" class="lucide-icon" aria-hidden="true"></span>
                                        <span><?php p($l->t('Download')); ?><span class="pc-sr-only"><?php p($l->t('(opens in a new tab)')); ?></span></span>
                                    </a>
                                    <?php if ($canManageFiles): ?>
                                        <button type="button"
                                            class="button danger ghost delete-file-btn"
                                            data-delete-url="<?php p($urlGenerator->linkToRoute('projectcheck.project_file.deletePost', ['projectId' => $projectId, 'fileId' => $file->getId()])); ?>"
                                            data-file-name="<?php p($file->getDisplayName()); ?>"
                                            aria-label="<?php p($l->t('Delete %s', [$file->getDisplayName()])); ?>">
                                            <span data-lucide="trash-2" class="lucide-icon" aria-hidden="true"></span>
                                            <span><?php p($l->t('Delete')); ?></span>
                                        </button>
                                    <?php endif; ?>
                                </div>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php elseif ($canManageFiles): ?>
                    <div class="pc-file-dropzone pc-file-dropzone--empty"
                        id="project-files-dropzone"
                        tabindex="0"
                        role="button"
                        aria-controls="project_files_upload"
                        aria-describedby="pc-files-upload-hint"
                        aria-label="<?php p($l->t('Upload project files: drag and drop here, or press Enter to choose files.')); ?>">
                        <div class="pc-file-dropzone__icon-wrap" aria-hidden="true">
                            <span data-lucide="upload-cloud" class="lucide-icon pc-file-dropzone__icon"></span>
                        </div>
                        <p class="pc-file-dropzone__title"><?php p($l->t('Drop files here to upload')); ?></p>
                        <p class="pc-file-dropzone__lead">
                            <?php p($l->t('Add contracts, briefs, or other documents — drag and drop, or press Enter to browse.')); ?>
                        </p>
                        <p class="pc-file-dropzone__hint" id="pc-files-upload-hint">
                            <?php p($l->t('Up to %1$d files per upload, %2$s each. Executable file types are blocked.', [$maxFiles, $fileLimitLabel])); ?>
                        </p>
                    </div>
                <?php else: ?>
                    <?php
                    $iconLucide = 'folder';
                    $title = $l->t('No files uploaded yet');
                    $description = $l->t('Once a project manager adds files, they will appear here.');
                    include __DIR__ . '/parts/pc-empty-state.php';
                    unset($iconLucide, $title, $description);
                    ?>
                <?php endif; ?>
            </div>
        </div>

        <!-- Recent Time Entries (same table chrome as /time-entries index) -->
        <?php if (!empty($timeEntries)): ?>
            <?php
            $colDate = $l->t('Date');
            $colUser = $l->t('User');
            $colHours = $l->t('Hours');
            $colSettlement = $l->t('Settlement');
            $colDescription = $l->t('Description');
            $colActions = $l->t('Actions');
            $currentUserId = (string)($_['userId'] ?? '');
            $timeEntryUserNames = is_array($_['timeEntryUserNames'] ?? null) ? $_['timeEntryUserNames'] : [];
            ?>
            <div class="section pc-section pc-list-panel" id="time-entries-section" aria-labelledby="pc-time-entries-heading">
                <div class="section-header">
                    <h3 id="pc-time-entries-heading"><i data-lucide="clock" class="lucide-icon primary" aria-hidden="true"></i> <?php p($l->t('Recent time entries')); ?></h3>
                    <p><?php p($l->t('Hours logged on this project.')); ?></p>
                    <div class="section-header-actions">
                        <?php if ($canAddTimeEntry): ?>
                            <?php if ($usingAdminTimeEntryOverride): ?>
                                <span class="pc-admin-override-badge" title="<?php p($l->t('You can log time on this project because of your administrator role, not because you are on the team.')); ?>">
                                    <span data-lucide="shield-check" class="lucide-icon" aria-hidden="true"></span>
                                    <span class="pc-admin-override-badge__text"><?php p($l->t('Admin override')); ?></span>
                                </span>
                            <?php endif; ?>
                            <a href="<?php p($urlGenerator->linkToRoute('projectcheck.time_entry.create', ['project_id' => $projectId])); ?>" class="button secondary">
                                <span data-lucide="plus" class="lucide-icon" aria-hidden="true"></span>
                                <?php p($l->t('Add time entry')); ?>
                            </a>
                        <?php endif; ?>
                    </div>
                </div>
                <div class="pc-list-table-wrap" tabindex="0" role="region" aria-label="<?php p($l->t('Recent time entries')); ?>">
                    <table class="grid pc-data-table time-entries-table pc-table--responsive">
                        <caption class="pc-sr-only"><?php p($l->t('Recent time entries')); ?></caption>
                        <thead>
                            <tr>
                                <th scope="col"><?php p($colDate); ?></th>
                                <th scope="col"><?php p($colUser); ?></th>
                                <th scope="col" class="col-hours"><?php p($colHours); ?></th>
                                <th scope="col" class="col-settlement"><?php p($colSettlement); ?></th>
                                <th scope="col"><?php p($colDescription); ?></th>
                                <th scope="col" class="col-actions"><?php p($colActions); ?></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($timeEntries as $entry): ?>
                                <?php
                                if (!($entry instanceof \OCA\ProjectCheck\Db\TimeEntry)) {
                                    continue;
                                }
                                $entryHours = (float)($entry->getHours() ?? 0);
                                $entryBillingStatus = $entry->getBillingStatus();
                                $entryDescription = (string)($entry->getDescription() ?? '');
                                $entryLocked = $entry->isBillingLocked();
                                $entryOwned = $entry->isOwnedBy($currentUserId);
                                ?>
                                <tr data-entry-id="<?php p($entry->getId()); ?>">
                                    <td data-label="<?php p($colDate); ?>"><?php p($entry->getDate() ? $entry->getDate()->format('d.m.Y') : ''); ?></td>
                                    <td data-label="<?php p($colUser); ?>"><?php p($timeEntryUserNames[(string)$entry->getUserId()] ?? (string)$entry->getUserId()); ?></td>
                                    <td class="col-hours" data-label="<?php p($colHours); ?>">
                                        <span class="time-entries-hours-value"><?php p($fmt ? $fmt->hours($entryHours) : number_format($entryHours, 2) . 'h'); ?></span>
                                    </td>
                                    <td class="col-settlement" data-label="<?php p($colSettlement); ?>">
                                        <?php
                                        $chipKind = 'status';
                                        $chipValue = $entryBillingStatus;
                                        include __DIR__ . '/parts/settlement-chip.php';
                                        ?>
                                    </td>
                                    <td class="description-cell" data-label="<?php p($colDescription); ?>"<?php if ($entryDescription !== ''): ?> title="<?php p($entryDescription); ?>"<?php endif; ?>>
                                        <span class="description-cell__text"><?php p($entryDescription); ?></span>
                                    </td>
                                    <td class="col-actions" data-label="<?php p($colActions); ?>">
                                        <div class="action-items" role="group" aria-label="<?php p($l->t('Time entry actions')); ?>">
                                            <a href="<?php p($urlGenerator->linkToRoute('projectcheck.time_entry.show', ['id' => $entry->getId()])); ?>"
                                                class="action-item action-item--view" title="<?php p($l->t('View Details')); ?>"
                                                aria-label="<?php p($l->t('View time entry details')); ?>">
                                                <span data-lucide="eye" class="lucide-icon" aria-hidden="true"></span>
                                            </a>
                                            <?php if ($entryOwned && !$entryLocked): ?>
                                                <a href="<?php p($urlGenerator->linkToRoute('projectcheck.time_entry.edit', ['id' => $entry->getId()])); ?>"
                                                    class="action-item action-item--edit" title="<?php p($l->t('Edit Time Entry')); ?>"
                                                    aria-label="<?php p($l->t('Edit time entry')); ?>">
                                                    <span data-lucide="edit" class="lucide-icon" aria-hidden="true"></span>
                                                    <span class="action-item__label pc-sr-only"><?php p($l->t('Edit')); ?></span>
                                                </a>
                                            <?php elseif ($entryOwned && $entryLocked): ?>
                                                <span class="action-item action-item--locked"
                                                    title="<?php p($l->t('Invoiced or paid entries are locked. Ask a project manager to reopen this entry to change it.')); ?>">
                                                    <span data-lucide="lock" class="lucide-icon" aria-hidden="true"></span>
                                                    <span class="pc-sr-only"><?php p($l->t('Locked — invoiced or paid entries cannot be edited or deleted.')); ?></span>
                                                </span>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <div class="pc-list-panel__footer">
                    <a href="<?php p($urlGenerator->linkToRoute('projectcheck.time_entry.index', ['project_id' => $projectId])); ?>" class="button secondary">
                        <?php p($l->t('View all time entries')); ?>
                    </a>
                </div>
            </div>
        <?php else: ?>
            <div class="section pc-section" id="time-entries-section" aria-labelledby="pc-time-entries-heading">
                <div class="section-header">
                    <h3 id="pc-time-entries-heading"><i data-lucide="clock" class="lucide-icon primary" aria-hidden="true"></i> <?php p($l->t('Time entries')); ?></h3>
                    <p><?php p($l->t('Hours logged on this project.')); ?></p>
                </div>
                <div class="section-content">
                    <?php
                    $iconLucide = 'clock';
                    $title = $l->t('No time entries yet');
                    $description = $l->t('Start tracking time for this project by adding your first time entry.');
                    if ($canAddTimeEntry) {
                        $ctaHref = $urlGenerator->linkToRoute('projectcheck.time_entry.create', ['project_id' => $projectId]);
                        $ctaLabel = $l->t('Add first time entry');
                        if ($usingAdminTimeEntryOverride) {
                            $description = $l->t('Start tracking time. You can log your own time here because of your administrator role, even though you are not on the team.');
                        }
                    } else {
                        $hint = $l->t('Time tracking is not available for this project status. Change status to Active or On Hold to add entries.');
                    }
                    include __DIR__ . '/parts/pc-empty-state.php';
                    unset($iconLucide, $title, $description, $ctaHref, $ctaLabel, $hint, $ctaTag, $ctaFor, $ctaIconLucide);
                    ?>
                </div>
            </div>
        <?php endif; ?>

        <!-- Team Members -->
        <?php
        $teamMembersActive = $_['teamMembersActive'] ?? [];
        $teamMembersFormer = $_['teamMembersFormer'] ?? [];
        $hasAnyTeam = !empty($teamMembersActive) || !empty($teamMembersFormer);
        $showTeamSection = $hasAnyTeam || (!empty($canAddTeamMember) && $canAddTeamMember);
        ?>
        <?php if ($showTeamSection): ?>
            <div class="section pc-section" id="team-section" aria-labelledby="pc-team-heading">
                <div class="section-header">
                    <h3 id="pc-team-heading"><i data-lucide="users" class="lucide-icon primary" aria-hidden="true"></i> <?php p($l->t('Team')); ?></h3>
                    <p><?php p($l->t('People who can log time on this project. Rates depend on the pricing method above.')); ?></p>
                    <?php if (!empty($canAddTeamMember) && $canAddTeamMember): ?>
                    <div class="section-header-actions">
                            <button type="button" class="button secondary" id="add-team-member-btn" aria-haspopup="dialog" aria-controls="addTeamMemberModal" aria-expanded="false">
                                <span data-lucide="plus" class="lucide-icon" aria-hidden="true"></span>
                                <?php p($l->t('Add team member')); ?>
                            </button>
                    </div>
                    <?php endif; ?>
                </div>
                <div class="section-content">
                    <?php if (!empty($canManageMembers)): ?>
                        <p class="form-hint pc-team-role-help"><?php p($l->t('Project managers can mark hours as invoiced or paid for this project.')); ?></p>
                    <?php endif; ?>
                    <?php if (!empty($teamMembersActive)): ?>
                    <div class="team-members-list" role="list" aria-label="<?php p($l->t('Current team')); ?>">
                        <?php foreach ($teamMembersActive as $member): ?>
                            <?php $memberIsManager = \OCA\ProjectCheck\Util\ProjectMemberRole::isManager((string)($member['role'] ?? '')); ?>
                            <div class="team-member-item" role="listitem">
                                <div class="member-avatar">
                                    <div class="avatar-initial" aria-hidden="true"><?php p(strtoupper(substr($member['name'] ?? 'U', 0, 1))); ?></div>
                                </div>
                                <div class="member-info">
                                    <span class="member-name"><?php p($member['name'] ?? $l->t('Unknown')); ?>
                                        <span class="pc-badge <?php echo $memberIsManager ? 'pc-badge--manager' : 'pc-badge--neutral'; ?> pc-role-badge">
                                            <?php p($memberIsManager ? $l->t('Project manager') : $l->t('Member')); ?>
                                        </span>
                                    </span>
                                </div>
                                <div class="member-hours">
                                    <span class="hours-label"><?php p($l->t('Hours:')); ?></span>
                                    <span class="hours-value"><?php p($member['hours'] ?? 0); ?></span>
                                </div>
                                <?php if (($costRateMode ?? '') === 'project_member' && !empty($canManageMembers)): ?>
                                <div class="member-rate pc-member-rate" role="group" aria-labelledby="member-rate-label-<?php p((string)($member['user_id'] ?? '')); ?>">
                                    <span class="pc-member-rate__label" id="member-rate-label-<?php p((string)($member['user_id'] ?? '')); ?>"><?php p($l->t('Hourly rate')); ?></span>
                                    <?php if (isset($member['current_rate']) && $member['current_rate'] !== null): ?>
                                        <span class="pc-member-rate-current"><?php p($fmt ? $fmt->currency((float)$member['current_rate']) : $currencyCode . ' ' . number_format((float)$member['current_rate'], 2)); ?> <?php p($l->t('(today)')); ?></span>
                                    <?php else: ?>
                                        <span class="pc-member-rate-current pc-member-rate-current--missing"><?php p($l->t('No rate yet')); ?></span>
                                    <?php endif; ?>
                                    <div class="pc-member-rate__form">
                                        <label class="pc-sr-only" for="member-rate-<?php p((string)($member['user_id'] ?? '')); ?>"><?php p($l->t('New hourly rate')); ?></label>
                                        <input type="number" class="form-input pc-member-rate-input" id="member-rate-<?php p((string)($member['user_id'] ?? '')); ?>" min="0.01" step="0.01" inputmode="decimal" placeholder="<?php p($l->t('New rate')); ?>" aria-describedby="member-rate-hint-<?php p((string)($member['user_id'] ?? '')); ?>">
                                        <label class="pc-sr-only" for="member-rate-date-<?php p((string)($member['user_id'] ?? '')); ?>"><?php p($l->t('Effective from')); ?></label>
                                        <input type="date" class="form-input pc-member-rate-date" id="member-rate-date-<?php p((string)($member['user_id'] ?? '')); ?>" lang="<?php p($htmlLang); ?>" max="<?php p(gmdate('Y-m-d')); ?>" value="<?php p(gmdate('Y-m-d')); ?>" aria-describedby="member-rate-hint-<?php p((string)($member['user_id'] ?? '')); ?>">
                                        <button type="button" class="button secondary pc-member-rate-save" data-update-url="<?php p((string)($member['update_rate_url'] ?? '')); ?>"><?php p($l->t('Save rate')); ?></button>
                                    </div>
                                    <p class="form-hint" id="member-rate-hint-<?php p((string)($member['user_id'] ?? '')); ?>"><?php p($l->t('Past time entries keep their previous rate.')); ?></p>
                                    <p class="pc-member-rate-error" role="status" aria-live="polite"></p>
                                </div>
                                <?php endif; ?>
                                <div class="member-actions">
                                    <?php if (!empty($canViewMemberProfiles) && !empty($member['profile_url'])): ?>
                                        <a class="action-btn member-profile-btn"
                                            href="<?php p((string)$member['profile_url']); ?>"
                                            title="<?php p($l->t('Open profile of %s', [$member['name'] ?? $l->t('Unknown')])); ?>"
                                            aria-label="<?php p($l->t('Open profile of %s', [$member['name'] ?? $l->t('Unknown')])); ?>">
                                            <span data-lucide="user" class="lucide-icon" aria-hidden="true"></span>
                                        </a>
                                    <?php endif; ?>
                                    <?php if (!empty($canViewMemberTimeEntries) && !empty($member['user_id'])): ?>
                                        <a class="action-btn member-timeentries-btn"
                                            href="<?php p($urlGenerator->linkToRoute('projectcheck.time_entry.index', ['project_id' => $projectId, 'user_id' => (string)($member['user_id'] ?? '')])); ?>"
                                            title="<?php p($l->t('View time entries for %s', [$member['name'] ?? $l->t('Unknown')])); ?>"
                                            aria-label="<?php p($l->t('View time entries for %s', [$member['name'] ?? $l->t('Unknown')])); ?>">
                                            <span data-lucide="clock" class="lucide-icon" aria-hidden="true"></span>
                                        </a>
                                    <?php endif; ?>
                                    <?php if (!empty($canManageMembers) && $canManageMembers && empty($member['is_former'])): ?>
                                        <button type="button" class="action-btn pc-role-toggle-btn"
                                            data-user-id="<?php p((string)($member['user_id'] ?? '')); ?>"
                                            data-member-name="<?php p($member['name'] ?? $l->t('Unknown')); ?>"
                                            data-current-role="<?php p($memberIsManager ? 'Manager' : 'Member'); ?>"
                                            title="<?php p($memberIsManager ? $l->t('Make member') : $l->t('Make project manager')); ?>"
                                            aria-label="<?php p($memberIsManager
                                                ? $l->t('Remove project manager role from %s', [$member['name'] ?? $l->t('Unknown')])
                                                : $l->t('Make %s a project manager', [$member['name'] ?? $l->t('Unknown')])); ?>">
                                            <span data-lucide="<?php p($memberIsManager ? 'user-minus' : 'user-cog'); ?>" class="lucide-icon" aria-hidden="true"></span>
                                        </button>
                                        <button type="button" class="action-btn remove-member-btn"
                                            data-member-id="<?php p($member['id'] ?? ''); ?>"
                                            data-user-id="<?php p($member['user_id'] ?? ''); ?>"
                                            data-delete-url="<?php p($urlGenerator->linkToRoute('projectcheck.project.removeTeamMemberPost', ['id' => $projectId, 'userId' => (string)($member['user_id'] ?? '')])); ?>"
                                            data-impact-url="<?php p($urlGenerator->linkToRoute('projectcheck.project_member.getDeletionImpact', ['id' => (int)($member['id'] ?? 0)])); ?>"
                                            data-member-name="<?php p($member['name'] ?? $l->t('Unknown')); ?>"
                                            title="<?php p($l->t('Remove from project')); ?>"
                                            aria-label="<?php p($l->t('Remove %s from project', [$member['name'] ?? $l->t('Unknown')])); ?>">
                                            <span data-lucide="trash-2" class="lucide-icon" aria-hidden="true"></span>
                                        </button>
                                    <?php endif; ?>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                    <?php endif; ?>
                    <?php if (!empty($teamMembersFormer)): ?>
                    <div class="team-former-section" role="region" aria-labelledby="team-former-heading">
                        <h4 class="team-former-heading" id="team-former-heading"><?php p($l->t('Former team members (account removed)')); ?></h4>
                        <p class="team-former-help" id="team-former-desc"><?php p($l->t('Historical list — time entries and roles are kept. These accounts no longer sign in to Nextcloud.')); ?></p>
                    <div class="team-members-list team-members-list--former" role="list" aria-describedby="team-former-desc" aria-label="<?php p($l->t('Former team members')); ?>">
                        <?php foreach ($teamMembersFormer as $member): ?>
                            <div class="team-member-item team-member-item--former" role="listitem">
                                <div class="member-avatar">
                                    <div class="avatar-initial" aria-hidden="true"><?php p(strtoupper(substr($member['name'] ?? 'U', 0, 1))); ?></div>
                                </div>
                                <div class="member-info">
                                    <span class="member-name"><?php p($member['name'] ?? $l->t('Unknown')); ?>
                                        <span class="pc-badge pc-badge--neutral"><?php p($l->t('Former')); ?></span>
                                    </span>
                                </div>
                                <div class="member-hours">
                                    <span class="hours-label"><?php p($l->t('Hours:')); ?></span>
                                    <span class="hours-value"><?php p($member['hours'] ?? 0); ?></span>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                    </div>
                    <?php endif; ?>
                    <?php if (empty($teamMembersActive) && empty($teamMembersFormer)): ?>
                    <?php
                    $iconLucide = 'users';
                    $title = $l->t('No team members yet');
                    $description = $l->t('Add the first person to this project to start collaboration and time tracking.');
                    $ariaLive = 'polite';
                    if (!empty($canAddTeamMember) && $canAddTeamMember) {
                        $ctaTag = 'button';
                        $ctaLabel = $l->t('Add first team member');
                        $ctaIconLucide = 'plus';
                        $ctaAriaControls = 'addTeamMemberModal';
                        $ctaAriaHasPopup = 'dialog';
                        $ctaData = ['action' => 'open-add-team-member'];
                    }
                    include __DIR__ . '/parts/pc-empty-state.php';
                    unset($iconLucide, $title, $description, $ariaLive, $role, $ctaHref, $ctaLabel, $hint, $ctaTag, $ctaFor, $ctaIconLucide, $ctaAriaControls, $ctaAriaHasPopup, $ctaData);
                    ?>
                    <?php endif; ?>
                </div>
            </div>
        <?php endif; ?>
<?php include __DIR__ . '/common/page-end.php'; ?>

<?php
    $hasStatusModal = !empty($canChangeStatus) && $canChangeStatus && $allowedStatusTargets !== [];
?>
<?php if ($hasStatusModal): ?>
<div id="statusChangeModal" class="modal projectcheck-dialog" style="display: none;" role="dialog" aria-modal="true" aria-hidden="true" aria-labelledby="statusChangeModalTitle">
    <div class="modal-content projectcheck-dialog__panel">
        <div class="modal-header projectcheck-dialog__header">
            <h3 id="statusChangeModalTitle"><?php p($l->t('Change project status')); ?></h3>
            <button type="button" class="close" id="close-status-modal" aria-label="<?php p($l->t('Close')); ?>"><span aria-hidden="true">&times;</span></button>
        </div>
        <div class="modal-body projectcheck-dialog__body">
            <p class="projectcheck-dialog__help" id="statusChangeHelp"><?php p($l->t('Choose the next state. Archived projects are hidden from your default list and do not accept new time until reactivated.')); ?></p>
            <form id="statusChangeForm">
                <div class="form-group">
                    <label for="newStatus"><?php p($l->t('New status')); ?></label>
                    <select id="newStatus" name="status" required aria-describedby="statusChangeHelp">
                        <?php foreach ($allowedStatusTargets as $target): ?>
                            <option value="<?php p($target); ?>"><?php p($l->t($target)); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label for="statusReason"><?php p($l->t('Note (optional)')); ?></label>
                    <textarea id="statusReason" name="reason" rows="3" maxlength="2000" autocomplete="off"></textarea>
                </div>
            </form>
        </div>
        <div class="modal-footer projectcheck-dialog__footer">
            <button type="button" class="button secondary" id="cancel-status-change"><?php p($l->t('Cancel')); ?></button>
            <button type="button" class="button primary" id="submit-status-change" data-default-label="<?php p($l->t('Update status')); ?>" data-busy-label="<?php p($l->t('Updating status…')); ?>"><?php p($l->t('Update status')); ?></button>
        </div>
    </div>
</div>
<?php endif; ?>

<?php if (!empty($settlementInfo['can_settle'])): ?>
<!-- Project-level settle confirm modal (feature spec §12.3): preview numbers + optional date range, then apply with token. -->
<div id="projectSettleModal" class="modal projectcheck-dialog" style="display: none;" role="dialog" aria-modal="true" aria-hidden="true" aria-labelledby="projectSettleTitle" aria-describedby="projectSettleHelp">
    <div class="modal-content projectcheck-dialog__panel">
        <div class="modal-header projectcheck-dialog__header">
            <h3 id="projectSettleTitle"><?php p($l->t('Invoice all open hours')); ?></h3>
            <button type="button" class="close" id="close-project-settle-modal" aria-label="<?php p($l->t('Close')); ?>"><span aria-hidden="true">&times;</span></button>
        </div>
        <div class="modal-body projectcheck-dialog__body">
            <p class="projectcheck-dialog__help" id="projectSettleHelp"></p>
            <form id="projectSettleForm">
                <fieldset class="pc-settle-daterange">
                    <legend><?php p($l->t('Only include a date range (optional)')); ?></legend>
                    <div class="pc-settle-daterange__row">
                        <div class="form-group">
                            <label for="settleDateFrom"><?php p($l->t('From')); ?></label>
                            <input type="date" id="settleDateFrom" name="date_from" class="form-input" lang="<?php p($htmlLang); ?>">
                        </div>
                        <div class="form-group">
                            <label for="settleDateTo"><?php p($l->t('To')); ?></label>
                            <input type="date" id="settleDateTo" name="date_to" class="form-input" lang="<?php p($htmlLang); ?>">
                        </div>
                    </div>
                    <p class="form-hint"><?php p($l->t('Leave empty to include all dates.')); ?></p>
                </fieldset>
            </form>
            <div class="pc-settle-preview" id="projectSettlePreview" role="status" aria-live="polite"></div>
        </div>
        <div class="modal-footer projectcheck-dialog__footer">
            <button type="button" class="button secondary" id="cancel-project-settle"><?php p($l->t('Cancel')); ?></button>
            <button type="button" class="button primary" id="confirm-project-settle" disabled
                data-default-label="<?php p($l->t('Confirm')); ?>"
                data-busy-label="<?php p($l->t('Working…')); ?>"><?php p($l->t('Confirm')); ?></button>
        </div>
    </div>
</div>
<?php endif; ?>

<?php
    $addTeamUrl = $addTeamMemberUrl !== null
        ? $addTeamMemberUrl
        : $urlGenerator->linkToRoute('projectcheck.project.addTeamMember', ['id' => $projectId]);
    $addAllTeamUrl = $urlGenerator->linkToRoute('projectcheck.project.addAllTeamMembers', ['id' => $projectId]);
    $requiresMemberRate = ($costRateMode ?? '') === \OCA\ProjectCheck\Util\CostRateMode::PROJECT_MEMBER;
?>
<?php if (!empty($canAddTeamMember) && $canAddTeamMember): ?>
<div id="addTeamMemberModal" class="modal projectcheck-dialog<?php echo $requiresMemberRate ? ' projectcheck-dialog--member-rate' : ''; ?>" style="display: none;" role="dialog" aria-modal="true" aria-hidden="true" aria-labelledby="addTeamMemberTitle" aria-describedby="addMemberHelp addMemberSteps<?php echo $requiresMemberRate ? ' teamMemberRateHint' : ''; ?>">
    <div class="modal-content projectcheck-dialog__panel projectcheck-dialog__panel--member">
        <div class="modal-header projectcheck-dialog__header">
            <div class="projectcheck-dialog__title-group">
                <span class="projectcheck-dialog__eyebrow"><?php p($l->t('Project team')); ?></span>
                <h3 id="addTeamMemberTitle"><?php p($l->t('Add team member')); ?></h3>
            </div>
            <button type="button" class="close" id="close-add-member-modal" aria-label="<?php p($l->t('Close')); ?>"><span aria-hidden="true">&times;</span></button>
        </div>
        <div class="modal-body projectcheck-dialog__body">
            <div class="projectcheck-dialog__intro">
                <p class="projectcheck-dialog__help" id="addMemberHelp"><?php
                    if ($requiresMemberRate) {
                        p($l->t('This project uses a separate hourly rate for each team member. Search for a person, then enter their rate before adding them.'));
                    } else {
                        p($l->t('Search the Nextcloud user directory and choose exactly one active account. Existing project members are hidden.'));
                    }
                ?></p>
                <ol class="projectcheck-dialog__steps" id="addMemberSteps">
                    <li><?php p($l->t('Search')); ?></li>
                    <li><?php p($l->t('Select')); ?></li>
                    <?php if ($requiresMemberRate) { ?>
                    <li><?php p($l->t('Set rate')); ?></li>
                    <?php } ?>
                    <li><?php p($l->t('Add')); ?></li>
                </ol>
            </div>
            <form id="addTeamMemberForm" method="post" class="team-user-picker" autocomplete="off" novalidate>
                <div class="form-group team-user-picker__search-card">
                    <label for="teamMemberSearch" class="team-user-picker__label"><?php p($l->t('Find a person')); ?> <span class="required-star" aria-hidden="true">*</span></label>
                    <input type="text" id="teamMemberSearch" required autocomplete="off" inputmode="search" aria-describedby="addMemberHelp teamMemberHint add-team-member-error" aria-errormessage="add-team-member-error" class="form-input team-user-picker__input" placeholder="<?php p($l->t('Type at least 2 characters…')); ?>" role="combobox" aria-autocomplete="list" aria-expanded="false" aria-controls="teamMemberSearchResults" />
                    <input type="hidden" id="teamMemberUserId" name="user_id" />
                    <p class="form-hint" id="teamMemberHint"><?php p($l->t('Start typing, then select one person from the list.')); ?></p>
                    <div id="teamMemberSearchResults" class="team-user-search-results projectcheck-entity-picker__suggest" aria-label="<?php p($l->t('Matching users')); ?>" aria-live="polite" hidden></div>
                    <div id="teamMemberSelected" class="team-user-selected" hidden>
                        <span class="team-user-selected__label"><?php p($l->t('Selected:')); ?></span>
                        <span id="teamMemberSelectedText" class="team-user-selected__text"></span>
                        <button type="button" id="teamMemberSelectedClear" class="team-user-selected__clear"><?php p($l->t('Change')); ?></button>
                    </div>
                </div>
                <?php if ($requiresMemberRate) { ?>
                <fieldset class="team-member-rate-card" id="teamMemberRateGroup">
                    <legend class="team-member-rate-card__legend"><?php p($l->t('Hourly rate for this person')); ?></legend>
                    <p class="form-hint team-member-rate-card__intro" id="teamMemberRateHint">
                        <?php p($l->t('This rate applies to all time they log on this project from today. You can set a new rate with an effective date later.')); ?>
                    </p>
                    <div class="form-group team-member-rate-card__field">
                        <label for="teamMemberHourlyRate">
                            <?php p($l->t('Hourly rate (%s)', [$currencyCode])); ?>
                            <span class="required-star" aria-hidden="true">*</span>
                        </label>
                        <div class="team-member-rate-card__input-row">
                            <input type="number" id="teamMemberHourlyRate" name="hourly_rate" class="form-input team-member-rate-card__input"
                                min="0.01" step="0.01" inputmode="decimal" required
                                autocomplete="off"
                                aria-describedby="teamMemberRateHint add-team-member-error"
                                aria-errormessage="add-team-member-error"
                                placeholder="0.00">
                            <span class="team-member-rate-card__suffix" aria-hidden="true"><?php p($l->t('/hour')); ?></span>
                        </div>
                    </div>
                </fieldset>
                <?php } ?>
                <p id="add-team-member-error" class="projectcheck-dialog__error" role="status" aria-live="polite"></p>
            </form>
        </div>
        <div class="modal-footer projectcheck-dialog__footer">
            <button type="button" class="button secondary" id="cancel-add-member"><?php p($l->t('Cancel')); ?></button>
            <?php if (empty($hideAddAllTeam)): ?>
            <button type="button" class="button secondary" id="submit-add-all-team-members" data-default-label="<?php p($l->t('Add all users')); ?>" data-busy-label="<?php p($l->t('Adding all users…')); ?>"><?php p($l->t('Add all users')); ?></button>
            <?php endif; ?>
            <button type="button" class="button primary" id="submit-add-team-member" disabled title="<?php p($l->t('Select one user first')); ?>" data-default-label="<?php p($l->t('Add to project')); ?>" data-busy-label="<?php p($l->t('Adding…')); ?>"><?php p($l->t('Add to project')); ?></button>
        </div>
    </div>
</div>
<?php endif; ?>

<?php
    if (!isset($addTeamUrl)) {
        $addTeamUrl = $addTeamMemberUrl !== null
            ? $addTeamMemberUrl
            : $urlGenerator->linkToRoute('projectcheck.project.addTeamMember', ['id' => $projectId]);
        $addAllTeamUrl = $urlGenerator->linkToRoute('projectcheck.project.addAllTeamMembers', ['id' => $projectId]);
    }
    $projectDetailConfig = [
        'bulkAddSuccess' => $bulkAddSuccess,
        'requiresMemberRate' => $requiresMemberRate,
        'requestToken' => $_['requesttoken'] ?? '',
        'urls' => [
            'changeStatusPost' => $urlGenerator->linkToRoute('projectcheck.project.changeStatusPost', ['id' => $projectId]),
            'addTeam' => $addTeamUrl,
            'addAllTeam' => $addAllTeamUrl,
            'searchUsers' => $urlGenerator->linkToRoute('projectcheck.project.searchAssignableUsers', ['id' => $projectId]),
            'settlePreview' => (string)($_['settlementPreviewUrl'] ?? ''),
            'settleApply' => (string)($_['settlementApplyUrl'] ?? ''),
            'memberRoleTemplate' => (string)($_['memberRoleUrlTemplate'] ?? ''),
        ],
        'settlement' => [
            'canSettle' => !empty($settlementInfo['can_settle']),
            'messages' => [
                'invoiceOpenTitle' => $l->t('Invoice all open hours'),
                'invoiceOpenHelp' => $l->t('All open hours on this project will be marked as invoiced. Nothing is sent anywhere — this only updates the status in ProjectCheck.'),
                'markPaidTitle' => $l->t('Mark all invoiced hours as paid'),
                'markPaidHelp' => $l->t('All invoiced hours on this project will be marked as paid.'),
                'closeOutTitle' => $l->t('Close out project hours'),
                'closeOutHelpStep1' => $l->t('Step 1 of 2: invoice all open hours. After you confirm, you will review invoiced hours before marking them paid. Nothing skips the invoiced step.'),
                'closeOutHelpStep2' => $l->t('Step 2 of 2: mark all invoiced hours as paid. Numbers are counted again now so they stay accurate after step 1.'),
                'closeOutStepLabel' => $l->t('Step {step} of 2'),
                'previewLoading' => $l->t('Counting affected hours…'),
                'previewNone' => $l->t('No matching hours found — there is nothing to change.'),
                'previewSummary' => $l->t('{count} entries · {hours} h · {amount}'),
                'previewCapExceeded' => $l->t('Too many entries at once (more than {cap}). Narrow the date range and repeat the action for the rest.'),
                'previewFailed' => $l->t('Could not load the preview. Please try again.'),
                'applyFailed' => $l->t('The settlement action failed. Please try again.'),
                'applyConflict' => $l->t('The numbers changed while you were looking at them. The preview has been refreshed — please check again.'),
                'partialResult' => $l->t('{applied} entries updated, {failed} skipped (changed meanwhile).'),
                'closeOutSkipToPaid' => $l->t('No open hours left to invoice. Continuing with invoiced → paid.'),
                'roleConfirmManager' => $l->t('Make {name} a project manager? They can then mark hours as invoiced or paid for this project.'),
                'roleConfirmMember' => $l->t('Remove the project manager role from {name}?'),
                'roleDialogTitle' => $l->t('Change project role'),
                'roleDialogUnavailable' => $l->t('Could not open the confirmation dialog. Reload the page and try again.'),
                'roleFailed' => $l->t('Could not change the role. Please try again.'),
            ],
        ],
        'messages' => [
            'errorStatus' => $l->t('Error updating status'),
            'selectStatus' => $l->t('Please select a status.'),
            'errorGeneric' => $l->t('Something went wrong. Please try again.'),
            'addMemberError' => $l->t('Could not add team member'),
            'noUsersFound' => $l->t('No matching users found'),
            'chooseUser' => $l->t('Choose a user from the list'),
            'loadingUsers' => $l->t('Searching users…'),
            'enterMoreChars' => $l->t('Type at least 2 characters to search.'),
            'searchUsersError' => $l->t('User search failed. Check your connection and try again.'),
            'addAllMembers' => $l->t('Could not add all users to the project'),
            'memberRateRequired' => $l->t('Enter an hourly rate for this person before adding them to the project.'),
            'removeConfirm' => $l->t('Are you sure you want to remove this team member?'),
            'removeSuccess' => $l->t('Team member removed successfully'),
            'removeFailed' => $l->t('Failed to remove team member'),
            'removeError' => $l->t('Error removing team member. Please try again.'),
        ],
    ];
    $projectDetailFilesConfig = [
        'limits' => [
            'maxFiles' => \OCA\ProjectCheck\Service\ProjectFileService::MAX_FILES_PER_UPLOAD,
            'maxBytes' => \OCA\ProjectCheck\Service\ProjectFileService::MAX_FILE_SIZE_BYTES,
        ],
        'messages' => [
            'deleteConfirm' => $l->t('Delete this file?'),
            'deleteFailed' => $l->t('Could not delete the file. Please try again.'),
            'tooManyFiles' => $l->t('You can upload up to %d files at once.', [\OCA\ProjectCheck\Service\ProjectFileService::MAX_FILES_PER_UPLOAD]),
            'fileTooLarge' => $l->t('One or more files exceed the %s per-file limit.', [Util::humanFileSize(\OCA\ProjectCheck\Service\ProjectFileService::MAX_FILE_SIZE_BYTES)]),
            'noFiles' => $l->t('No files selected.'),
            'uploadFailed' => $l->t('Upload failed. Please try again.'),
            'uploading' => $l->t('Uploading files…'),
            'uploadStart' => $l->t('Upload started. Please wait…'),
            'inProgress' => $l->t('An upload is already in progress.'),
        ],
    ];
    $projectDetailRatesConfig = [
        'enabled' => $costRateMode === 'project_member',
        'messages' => [
            'ratePositive' => $l->t('Hourly rate must be a positive number'),
            'dateRequired' => $l->t('Effective-from date is required'),
            'saveFailed' => $l->t('Could not save rate'),
            'rateSaved' => $l->t('Rate saved. Past time entries keep their previous rate.'),
        ],
    ];
?>
<script nonce="<?php p($_['cspNonce'] ?? ''); ?>">
window.projectDetailConfig = <?php echo json_encode($projectDetailConfig, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_THROW_ON_ERROR); ?>;
window.projectDetailFilesConfig = <?php echo json_encode($projectDetailFilesConfig, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_THROW_ON_ERROR); ?>;
window.projectDetailRatesConfig = <?php echo json_encode($projectDetailRatesConfig, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_THROW_ON_ERROR); ?>;
</script>

