<?php
/** Explicit opt-in view load, using the existing administrator capability and session. */
defined('ABSPATH') || exit;
require_once __DIR__.'/includes/class-mmogame-learning-dashboard-view.php';

function mmogame_render_learning_dashboard(stdClass $game,int $period,array $counts): void {
    // All UI and data access are restricted to the same capability as research exports.
    if (!current_user_can('manage_options')) {
        return;
    }
    $views=MmoGame_Admin_Learning_Dashboard::views($game,$counts);
    echo '<section class="olg-learning-dashboard"><h3>'.esc_html__('Learning analytics','octopus-learning-games').'</h3>';
    if (!$views) {
        echo '<p>'.esc_html__('No individual attempt or event analytics for this session. Some collaborative Quiz modes have separate reports.','octopus-learning-games').'</p></section>';
        return;
    }
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only capability-protected navigation; no mutation or export.
    $requested=isset($_GET['olg_analytics']);
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only capability-protected navigation; no mutation or export.
    $view=$requested?filter_var( wp_unslash($_GET['olg_analytics']), FILTER_VALIDATE_REGEXP, array( 'options' => array( 'regexp' => '/^[a-z_]{1,60}$/D' ) ) ):$views[0];
    $valid=is_string($view) && in_array($view,$views,true);
    $active=$valid?$view:$views[0];
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only capability-protected navigation; no mutation or export.
    $page=isset($_GET['olg_analytics_page'])?MmoGame_Admin_History::number( filter_var( wp_unslash($_GET['olg_analytics_page']), FILTER_VALIDATE_REGEXP, array( 'options' => array( 'regexp' => '/^(0|[1-9][0-9]*)$/D' ) ) ) ):1;
    echo '<p>'.esc_html__('Choose a view to calculate metrics from this session’s stored records. Use the existing research CSV exports for the full data. Large reports are best loaded after play ends.','octopus-learning-games').'</p>';
    echo '<form method="get" action="'.esc_url(admin_url('admin.php')).'" class="olg-dashboard-controls">';
    echo '<input type="hidden" name="page" value="mmogame-grades"><input type="hidden" name="mmogameid" value="'.(int)$game->id.
        '"><input type="hidden" name="numgame" value="'.esc_attr((string)$period).'">';
    echo '<label for="olg-analytics-view">'.esc_html__('Analysis view','octopus-learning-games').'</label> ';
    echo '<select name="olg_analytics" id="olg-analytics-view">';
    $labels=MmoGame_Learning_Dashboard_View::labels();
    foreach ($views as $choice) {
        echo '<option value="'.esc_attr($choice).'"'.selected($active,$choice,false).'>'.esc_html($labels[$choice]).'</option>';
    }
    echo '</select> <button type="submit" class="button button-primary">'.esc_html__('Show analytics','octopus-learning-games').'</button></form>';
    // Never scan attempts or events on the ordinary history-page request.
    if (!$requested) {
        echo '</section>';
        return;
    }
    if (!$valid || $page===null || $page<1 || $page>MmoGame_Admin_Learning_Dashboard::MAX_PAGE) {
        echo '<p class="notice notice-error">'.esc_html__('Invalid analytics view or page. Choose a view again.','octopus-learning-games').'</p></section>';
        return;
    }
    if (str_starts_with($active,'event_')) {
        echo '<p>'.esc_html__('Event counts describe observed accepted actions only. Shared contexts and WordSearch finds have no individual transition rates; PWN proposals are not scored responses. Recording may have been off.','octopus-learning-games').'</p>';
    }
    try {
        $store=new MmoGame_Admin_Learning_Dashboard();
        $report=$store->dashboard((int)$game->id,$period,$active,$page);
        if (empty($report['ok'])) {
            // Never disclose database/lock details or partially computed metrics.
            echo '<p class="notice notice-warning">'.esc_html__('Analytics unavailable right now. The game may be busy or the selected session may have changed. Reload and retry.','octopus-learning-games').'</p>';
        } else {
            MmoGame_Learning_Dashboard_View::render($report,(int)$game->id,$period);
        }
    } catch (Throwable $exception) {
        echo '<p class="notice notice-error">'.esc_html__('Unable to compute analytics. Check that the database upgrade completed and reload.','octopus-learning-games').'</p>';
    }
    echo '</section>';
}
