<?php
declare(strict_types=1);
require __DIR__.'/admin-layout-start.php';
$statCards = [
    ['registered_lawyers', $stats['lawyers'], '♙', 'blue'],
    ['registered_clients', $stats['clients'], '♧', 'gold'],
    ['active_verified_lawyers', $stats['active_lawyers'], '✓', 'green'],
    ['pending_applications', $stats['pending_lawyers'], '◷', 'orange'],
    ['rejected_applications', $stats['rejected_lawyers'], '×', 'red'],
    ['suspended_accounts', $stats['suspended_accounts'], '⊘', 'red'],
    ['all_appointments', $stats['appointments'], '▣', 'blue'],
    ['pending_appointments', $stats['pending_appointments'], '◷', 'orange'],
    ['completed_appointments', $stats['completed_appointments'], '✓', 'green'],
    ['cancelled_rejected', $stats['cancelled_appointments'], '×', 'red'],
    ['platform_users', $stats['users'], '♙', 'gold'],
    ['registrations_week', $stats['new_week'], '↗', 'green'],
    ['registrations_month', $stats['new_month'], '↗', 'blue'],
];
$maxUsers = max(1, max(array_column($months, 'users')));
$maxAppointments = max(1, max(array_column($months, 'appointments')));
$maxAccounts = max(1, $stats['lawyers'], $stats['clients']);
$maxSpecialization = max(1, max(array_map(static fn (array $item): int => (int) $item['total'], $specializations) ?: [0]));
$analyticsMetrics = $analytics['metrics'];
$registrationGrowth = $analyticsMetrics['growth']['registrations'];
$bookingGrowth = $analyticsMetrics['growth']['bookings'];
$maxSupply = max(1, max(array_column($analytics['top_requested'], 'available_lawyers') ?: [0]));
$maxDemand = max(1, max(array_column($analytics['top_requested'], 'requests') ?: [0]));
$maxLocation = max(1, max(array_column($analytics['locations'], 'lawyers') ?: [0]));
$insightsUiCopy = [
    'insightHeading' => adminT('insights.insight_heading'),
    'recommendationHeading' => adminT('insights.recommendation_heading'),
    'recommendation' => adminT('insights.suggestion_label'),
    'insightsEmpty' => adminT('insights.insights_empty'),
    'insightsError' => adminT('insights.insights_error'),
    'chatError' => adminT('insights.chat_error'),
    'administrator' => adminT('layout.admin'),
    'assistant' => adminT('insights.chat_title'),
    'examples' => is_array($adminTranslations['insights']['chat_examples'] ?? null)
        ? $adminTranslations['insights']['chat_examples']
        : [],
];
$assistantUiCopy = [
    'welcome' => adminT('assistant.welcome'),
    'loading' => adminT('assistant.loading'),
    'confirming' => adminT('assistant.confirming'),
    'confirm' => adminT('assistant.confirm'),
    'cancel' => adminT('assistant.cancel'),
    'confirmBeforeAction' => adminT('assistant.confirm_before_action'),
    'resultTotal' => adminT('assistant.result_total'),
    'resultShown' => adminT('assistant.result_shown'),
    'noResults' => adminT('assistant.no_results'),
    'administrator' => adminT('layout.admin'),
    'assistant' => adminT('assistant.title'),
    'examples' => is_array($adminTranslations['assistant']['examples'] ?? null)
        ? $adminTranslations['assistant']['examples']
        : [],
];
?>
<div class="admin-page-intro"><div><p><?= e(adminT('dashboard.health')) ?></p><h2><?= e(adminT('dashboard.intro')) ?></h2><span><?= e(adminT('dashboard.database_totals')) ?></span></div></div>
<form class="admin-insights-filter" method="GET" action="<?= e(url('/admin')) ?>">
    <div><label for="insights-from"><?= e(adminT('insights.from')) ?></label><input id="insights-from" type="date" name="from" value="<?= e($analytics['filters']['from']) ?>" required></div>
    <div><label for="insights-to"><?= e(adminT('insights.to')) ?></label><input id="insights-to" type="date" name="to" value="<?= e($analytics['filters']['to']) ?>" required></div>
    <button class="admin-button" type="submit"><?= e(adminT('insights.apply')) ?></button>
    <?php if (Authentication::hasAdminPermission($user, 'reports')): ?>
        <a class="admin-button admin-button-outline" href="<?= e(url('/admin/reports/insights.csv?from='.rawurlencode($analytics['filters']['from']).'&to='.rawurlencode($analytics['filters']['to']))) ?>"><?= e(adminT('insights.export')) ?> ↓</a>
    <?php endif; ?>
</form>
<section class="admin-stat-grid admin-period-stat-grid" aria-label="<?= e(adminT('insights.period')) ?>">
    <?php foreach ([
        [adminT('insights.new_lawyers'), $analyticsMetrics['period_lawyer_registrations'], 'blue'],
        [adminT('insights.new_clients'), $analyticsMetrics['period_client_registrations'], 'gold'],
        [adminT('insights.period_bookings'), $analyticsMetrics['bookings']['total'], 'orange'],
        [adminT('insights.active_clients_period'), $analyticsMetrics['period_active_clients'], 'green'],
        [adminT('insights.active_lawyer_accounts'), $analyticsMetrics['lawyers']['active_accounts'], 'green'],
        [adminT('insights.inactive_lawyer_accounts'), $analyticsMetrics['lawyers']['inactive_accounts'], 'red'],
        [adminT('insights.active_client_accounts'), $analyticsMetrics['clients']['active'], 'blue'],
        [adminT('insights.inactive_client_accounts'), $analyticsMetrics['clients']['inactive'], 'red'],
    ] as [$label, $value, $color]): ?>
        <article class="admin-stat-card admin-period-stat"><span class="admin-stat-label"><?= e($label) ?></span><strong><?= e(number_format($value)) ?></strong><small><?= e($analytics['filters']['from'].' — '.$analytics['filters']['to']) ?></small></article>
    <?php endforeach; ?>
    <?php foreach ([
        [adminT('insights.registration_change'), $registrationGrowth],
        [adminT('insights.booking_change'), $bookingGrowth],
    ] as [$label, $growth]): ?>
        <article class="admin-stat-card admin-period-stat"><span class="admin-stat-label"><?= e($label) ?></span><strong><?= e(($growth['change'] > 0 ? '+' : '').number_format($growth['change'])) ?></strong><small><?= e(adminT('insights.previous_period').': '.number_format($growth['previous']).' · '.adminT('insights.period').': '.number_format($growth['current'])) ?></small><span class="admin-trend-badge trend-<?= e($growth['direction']) ?>"><?= e(adminT('insights.'.$growth['direction']).($growth['percent'] === null ? '' : ' · '.number_format($growth['percent'], 1).'%')) ?></span></article>
    <?php endforeach; ?>
    <article class="admin-stat-card admin-period-stat"><span class="admin-stat-label"><?= e(adminT('insights.lawyer_client_ratio')) ?></span><strong><?= e($analyticsMetrics['lawyer_client_ratio'] === null ? '—' : number_format($analyticsMetrics['lawyer_client_ratio'], 2).':1') ?></strong><small><?= e(adminT('insights.lawyers_per_client')) ?></small></article>
</section>
<div class="admin-booking-status-strip">
    <span><?= e(adminT('insights.period_bookings')) ?>:</span>
    <span class="status-pending"><?= e(adminT('statuses.pending')) ?> · <?= e(number_format($analyticsMetrics['bookings']['pending'])) ?></span>
    <span class="status-accepted"><?= e(adminT('statuses.accepted')) ?> · <?= e(number_format($analyticsMetrics['bookings']['accepted'])) ?></span>
    <span class="status-completed"><?= e(adminT('statuses.completed')) ?> · <?= e(number_format($analyticsMetrics['bookings']['completed'])) ?></span>
    <span class="status-cancelled"><?= e(adminT('statuses.cancelled').'/'.adminT('statuses.declined')) ?> · <?= e(number_format($analyticsMetrics['bookings']['cancelled'])) ?></span>
</div>
<section class="admin-chart-grid admin-insights-data-grid">
    <article class="admin-panel admin-specialization-chart">
        <div class="admin-panel-heading"><div><span><?= e(adminT('dashboard.directory_mix')) ?></span><h2><?= e(adminT('insights.specialization_supply')) ?></h2></div></div>
        <div class="admin-insight-chart-legend"><span><i class="legend-navy"></i><?= e(adminT('insights.available_lawyers')) ?></span><span><i class="legend-gold"></i><?= e(adminT('insights.requests')) ?></span></div>
        <?php foreach ($analytics['top_requested'] as $item): ?>
            <div class="admin-insight-breakdown-row">
                <div class="admin-insight-breakdown-label"><strong><?= e($item['name']) ?></strong><span><?= e(adminT('insights.lawyer_profiles').': '.$item['lawyers'].' · '.adminT('insights.requests').': '.$item['requests'].' ('.adminT('insights.previous_requests').': '.$item['previous_requests'].')') ?></span></div>
                <div class="admin-insight-dual-track" aria-label="<?= e($item['name'].': '.$item['available_lawyers'].' '.adminT('insights.available_lawyers').', '.$item['requests'].' '.adminT('insights.requests')) ?>"><i class="insight-supply-bar" style="width:<?= e(max(3, (int) round($item['available_lawyers'] / $maxSupply * 100))) ?>%"></i><i class="insight-demand-bar" style="width:<?= e(max(3, (int) round($item['requests'] / $maxDemand * 100))) ?>%"></i></div>
            </div>
        <?php endforeach; ?>
        <?php if ($analytics['top_requested'] === []): ?><div class="admin-empty-inline"><?= e(adminT('insights.no_specializations')) ?></div><?php endif; ?>
    </article>
    <article class="admin-panel">
        <div class="admin-panel-heading"><div><span><?= e(adminT('dashboard.directory_mix')) ?></span><h2><?= e(adminT('insights.location_distribution')) ?></h2></div></div>
        <?php foreach ($analytics['locations'] as $location): ?>
            <div class="admin-distribution-row"><span><?= e($location['name']) ?></span><strong><?= e($location['lawyers']) ?></strong><div><i style="width:<?= e(max(3, (int) round($location['lawyers'] / $maxLocation * 100))) ?>%"></i></div></div>
        <?php endforeach; ?>
        <?php if ($analytics['locations'] === []): ?><div class="admin-empty-inline"><?= e(adminT('insights.no_locations')) ?></div><?php endif; ?>
    </article>
</section>
<section class="admin-stat-grid" aria-label="<?= e(adminT('dashboard.statistics')) ?>">
    <?php foreach ($statCards as [$label, $value, $icon, $color]): ?><article class="admin-stat-card"><span class="admin-stat-icon admin-<?= e($color) ?>"><?= e($icon) ?></span><span class="admin-stat-label"><?= e(adminT('dashboard.'.$label)) ?></span><strong><?= e(number_format($value)) ?></strong><small><?= e(adminT('dashboard.database_count')) ?></small></article><?php endforeach; ?>
</section>
<section class="admin-chart-grid">
    <article class="admin-panel admin-chart-panel"><div class="admin-panel-heading"><div><span><?= e(adminT('dashboard.registration_growth')) ?></span><h2><?= e(adminT('dashboard.new_user_accounts')) ?></h2></div><span class="admin-chart-period"><?= e(adminT('dashboard.last_six_months')) ?></span></div>
        <div class="admin-bar-chart" role="img" aria-label="<?= e(adminT('dashboard.new_users_by_month')) ?>"><?php foreach ($months as $month): ?><div class="admin-chart-column"><div class="admin-bar-pair"><span class="admin-chart-bar admin-chart-bar-navy" style="height:<?= e(max(3,(int)round($month['users']/$maxUsers*100))) ?>%" title="<?= e($month['users'].' '.adminT('dashboard.total_users')) ?>"></span><span class="admin-chart-bar admin-chart-bar-gold" style="height:<?= e(max(3,(int)round($month['lawyers']/$maxUsers*100))) ?>%" title="<?= e($month['lawyers'].' '.adminT('dashboard.lawyers')) ?>"></span><span class="admin-chart-bar admin-chart-bar-green" style="height:<?= e(max(3,(int)round($month['clients']/$maxUsers*100))) ?>%" title="<?= e($month['clients'].' '.adminT('dashboard.clients')) ?>"></span></div><small><?= e($month['label']) ?></small></div><?php endforeach; ?></div>
        <div class="admin-chart-legend"><span><i class="legend-navy"></i><?= e(adminT('dashboard.platform_users')) ?></span><span><i class="legend-gold"></i><?= e(adminT('dashboard.lawyers')) ?></span><span><i class="legend-green"></i><?= e(adminT('dashboard.clients')) ?></span></div>
    </article>
    <article class="admin-panel admin-chart-panel"><div class="admin-panel-heading"><div><span><?= e(adminT('dashboard.appointment_activity')) ?></span><h2><?= e(adminT('dashboard.monthly_appointments')) ?></h2></div></div>
        <div class="admin-bar-chart" role="img" aria-label="<?= e(adminT('dashboard.appointments_by_month')) ?>"><?php foreach ($months as $month): ?><div class="admin-chart-column"><div class="admin-bar-pair admin-bar-single"><span class="admin-chart-bar admin-chart-bar-navy" style="height:<?= e(max(3,(int)round($month['appointments']/$maxAppointments*100))) ?>%" title="<?= e($month['appointments'].' '.adminT('dashboard.appointments')) ?>"></span></div><small><?= e($month['label']) ?></small></div><?php endforeach; ?></div><div class="admin-chart-legend"><span><i class="legend-navy"></i><?= e(adminT('dashboard.appointments')) ?></span></div>
    </article>
    <article class="admin-panel"><div class="admin-panel-heading"><div><span><?= e(adminT('dashboard.account_mix')) ?></span><h2><?= e(adminT('dashboard.lawyers_vs_clients')) ?></h2></div></div><div class="admin-account-mix"><div><span><?= e(adminT('dashboard.lawyers')) ?></span><strong><?= e(number_format($stats['lawyers'])) ?></strong><i style="width:<?= e(max(2,(int)round($stats['lawyers']/$maxAccounts*100))) ?>%"></i></div><div><span><?= e(adminT('dashboard.clients')) ?></span><strong><?= e(number_format($stats['clients'])) ?></strong><i style="width:<?= e(max(2,(int)round($stats['clients']/$maxAccounts*100))) ?>%"></i></div></div></article>
    <article class="admin-panel admin-specialization-chart"><div class="admin-panel-heading"><div><span><?= e(adminT('dashboard.directory_mix')) ?></span><h2><?= e(adminT('dashboard.lawyer_specializations')) ?></h2></div></div>
        <?php if ($specializations === []): ?><div class="admin-empty-inline"><?= e(adminT('dashboard.no_specializations')) ?></div><?php endif; ?>
        <?php foreach ($specializations as $item): ?><div class="admin-distribution-row"><span><?= e(specialtyLabel($item['specialization'])) ?></span><strong><?= e($item['total']) ?></strong><div><i style="width:<?= e(max(3,(int)round((int)$item['total']/$maxSpecialization*100))) ?>%"></i></div></div><?php endforeach; ?>
    </article>
    <article class="admin-panel admin-activity-panel"><div class="admin-panel-heading"><div><span><?= e(adminT('dashboard.platform_pulse')) ?></span><h2><?= e(adminT('dashboard.recent_activity')) ?></h2></div></div><div class="admin-activity-list">
        <?php foreach ($recentActivity as $activity): ?><div class="admin-activity-item"><span class="admin-activity-mark"></span><div><strong><?= e($activity['title']) ?></strong><p><?= e($activity['detail']) ?></p></div><time><?= e(dashboardDate($activity['created_at'])) ?></time></div><?php endforeach; ?>
        <?php if ($recentActivity === []): ?><div class="admin-empty-inline"><?= e(adminT('dashboard.activity_empty')) ?></div><?php endif; ?>
    </div></article>
</section>
<section class="admin-insights-interactive-grid" data-admin-insights
    data-insights-url="<?= e(url('/admin/insights?from='.rawurlencode($analytics['filters']['from']).'&to='.rawurlencode($analytics['filters']['to']))) ?>"
    data-chat-url="<?= e(url('/admin/insights/chat')) ?>"
    data-from="<?= e($analytics['filters']['from']) ?>"
    data-to="<?= e($analytics['filters']['to']) ?>">
    <article class="admin-panel admin-ai-insights-panel">
        <div class="admin-panel-heading"><div><span><?= e(adminT('insights.insight_heading')) ?></span><h2><?= e(adminT('insights.title')) ?></h2></div></div>
        <div class="admin-ai-insights-content" data-insights-results aria-live="polite">
            <p class="admin-insights-loading" data-insights-loading><?= e(adminT('insights.insights_loading')) ?></p>
            <div data-insight-list></div>
            <div data-recommendation-list></div>
            <p class="admin-insights-error" data-insights-error hidden></p>
        </div>
    </article>
    <article class="admin-panel admin-analytics-chat">
        <div class="admin-panel-heading"><div><span><?= e(adminT('insights.chat_title')) ?></span><h2><?= e(adminT('insights.chat_title')) ?></h2></div></div>
        <p class="admin-chat-intro"><?= e(adminT('insights.chat_intro')) ?></p>
        <div class="admin-chat-examples" data-chat-examples></div>
        <div class="admin-analytics-chat-messages" data-chat-messages aria-live="polite">
            <p class="admin-chat-welcome"><?= e(adminT('insights.chat_welcome')) ?></p>
        </div>
        <form class="admin-analytics-chat-form" method="POST" action="<?= e(url('/admin/insights/chat')) ?>" data-insights-chat-form>
            <label class="sr-only" for="analytics-question"><?= e(adminT('insights.chat_title')) ?></label>
            <textarea id="analytics-question" name="question" rows="2" maxlength="500" placeholder="<?= e(adminT('insights.chat_placeholder')) ?>" required></textarea>
            <input type="hidden" name="_token" value="<?= e($_SESSION['csrf']) ?>">
            <input type="hidden" name="from" value="<?= e($analytics['filters']['from']) ?>">
            <input type="hidden" name="to" value="<?= e($analytics['filters']['to']) ?>">
            <button class="admin-button" type="submit" data-chat-submit><?= e(adminT('insights.chat_send')) ?></button>
            <span class="admin-chat-loading" data-chat-loading hidden role="status"><?= e(adminT('insights.chat_thinking')) ?></span>
        </form>
        <p class="admin-insights-error" data-chat-error hidden role="alert"></p>
    </article>
    <script type="application/json" data-insights-copy><?= json_encode($insightsUiCopy, JSON_THROW_ON_ERROR | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) ?></script>
</section>
<section class="admin-insights-interactive-grid" data-admin-assistant
    data-ask-url="<?= e(url('/admin/assistant/ask')) ?>"
    data-confirm-url="<?= e(url('/admin/assistant/confirm')) ?>"
    data-discard-url="<?= e(url('/admin/assistant/discard')) ?>">
    <article class="admin-panel admin-analytics-chat">
        <div class="admin-panel-heading"><div><span><?= e(adminT('assistant.title')) ?></span><h2><?= e(adminT('assistant.title')) ?></h2></div></div>
        <p class="admin-chat-intro"><?= e(adminT('assistant.intro')) ?></p>
        <div class="admin-chat-examples" data-assistant-examples></div>
        <div class="admin-analytics-chat-messages" data-assistant-messages aria-live="polite">
            <p class="admin-chat-welcome" data-assistant-welcome><?= e(adminT('assistant.welcome')) ?></p>
        </div>
        <form class="admin-analytics-chat-form" method="POST" action="<?= e(url('/admin/assistant/ask')) ?>" data-admin-assistant-chat>
            <label class="sr-only" for="admin-assistant-question"><?= e(adminT('assistant.title')) ?></label>
            <textarea id="admin-assistant-question" name="question" rows="2" maxlength="500" placeholder="<?= e(adminT('assistant.placeholder')) ?>" required></textarea>
            <button class="admin-button" type="submit" data-assistant-submit><?= e(adminT('assistant.send')) ?></button>
            <span class="admin-chat-loading" data-assistant-loading hidden role="status"><?= e(adminT('assistant.loading')) ?></span>
        </form>
        <p class="admin-insights-error" data-assistant-error hidden role="alert"></p>
        <button class="admin-button admin-button-outline" type="button" data-assistant-clear><?= e(adminT('assistant.clear')) ?></button>
    </article>
    <script type="application/json" data-assistant-copy><?= json_encode($assistantUiCopy, JSON_THROW_ON_ERROR | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) ?></script>
</section>
<?php require __DIR__.'/admin-layout-end.php'; ?>
