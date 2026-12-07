<?php

/**
 * The isolated ord-status-labels and ord-status-timeline components (specs/069, slice 1).
 * Pages pass WC_Order objects so refunds keep the fulfilment history established by 010.
 * Terminal timelines require order history. No account template or endpoint is replaced here.
 *
 * @package MizzeySite
 */

declare(strict_types=1);

namespace MizzeySite\Theme\OrderStatus;

use MizzeySite\Orders\CustomerStatus;
use function MizzeySite\Theme\Components\element;
use function MizzeySite\Theme\Icons\icon;

defined('ABSPATH') || exit;

/** The pill alone, or the pill followed by its explanatory line for the order's status block. */
function status_label(\WC_Order|string $order, bool $with_line = false): string
{
    $view = CustomerStatus::view($order);
    $pill = element('span', ['class' => 'mizzey-status-label mizzey-status-label--' . $view['tone']],
        ('' === $view['icon'] ? '' : icon($view['icon'], ['size' => 16, 'class' => 'mizzey-status-icon ' . $view['icon']]))
        . element('span', ['class' => 'mizzey-status-label__text'], esc_html($view['label'])));
    return $with_line && '' !== $view['line']
        ? element('div', ['class' => 'mizzey-status'], $pill . element('p', ['class' => 'mizzey-status__line'], esc_html($view['line'])))
        : $pill;
}

/** Full route by default; the compact variant is the five segments beside the hub's order label. No step dates. */
function status_timeline(\WC_Order|string $order, bool $compact = false): string
{
    $view = CustomerStatus::view($order);
    if ([] === $view['route']) {
        return '';
    }
    if ($compact) {
        return compact_timeline($view);
    }
    $steps = '';
    $last = count($view['route']) - 1;
    foreach ($view['route'] as $index => $status) {
        $state = $index + 1 < $view['step'] ? 'done' : ($index + 1 === $view['step'] ? 'current' : 'later');
        if (in_array($view['status'], ['cancelled', 'refunded', 'delivery-failed'], true)) {
            $state = $index === $last ? 'current' : 'done';
        }
        $steps .= timeline_step($status, $state, $index === $last);
    }
    return element('ol', ['class' => 'mizzey-status-timeline', 'aria-label' => __('Order progress', 'mizzey-site')], $steps);
}

/** @param array{label:string,step:int,status:string,route:list<string>} $view */
function compact_timeline(array $view): string
{
    // Interrupted orders never fill the segment that would claim delivery.
    $reached = in_array('delivery-failed', $view['route'], true) ? count($view['route']) - 1 : $view['step'];
    $segments = '';
    for ($step = 1; $step <= 5; ++$step) {
        $segments .= element('span', ['class' => 'mizzey-status-timeline__segment' . ($step <= $reached ? ' is-done' : ''), 'aria-hidden' => 'true']);
    }
    /* translators: 1: customer status label, 2: reached step, 3: total steps. */
    $label = 0 === $reached ? $view['label'] : sprintf(__('%1$s, step %2$d of %3$d', 'mizzey-site'), $view['label'], $reached, 5);
    return element('span', ['class' => 'mizzey-status-timeline-compact', 'role' => 'img', 'aria-label' => $label], $segments);
}

function timeline_step(string $status, string $state, bool $last): string
{
    $view = CustomerStatus::get($status);
    $caption = esc_html($view['label']);
    if ('delivery-failed' === $status) {
        $caption .= element('span', ['class' => 'mizzey-status-timeline__separator', 'aria-hidden' => 'true'], ' · ')
            . element('span', ['class' => 'mizzey-status-timeline__note'], esc_html__('Not delivered', 'mizzey-site'));
    }
    $suffix = match ($state) {
        'done' => esc_html__(', completed', 'mizzey-site'),
        'current' => esc_html__(', current step', 'mizzey-site'),
        default => esc_html__(', not reached yet', 'mizzey-site'),
    };
    $caption .= element('span', ['class' => 'mizzey-visually-hidden'], $suffix);
    $mark = element('span', ['class' => 'mizzey-status-timeline__mark', 'aria-hidden' => 'true'], icon($view['icon'], ['size' => 20, 'class' => 'mizzey-status-icon ' . $view['icon']]));
    $line = $last ? '' : element('span', ['class' => 'mizzey-status-timeline__connector', 'aria-hidden' => 'true']);
    return element('li', [
        'class' => implode(' ', ['mizzey-status-timeline__step', 'mizzey-status-timeline__step--' . $view['tone']]),
        'data-status' => $status, 'data-state' => $state, 'aria-current' => 'current' === $state ? 'step' : null,
    ], element('span', ['class' => 'mizzey-status-timeline__rail'], $mark . $line)
        . element('span', ['class' => 'mizzey-status-timeline__caption'], $caption));
}

/** Account and native tracking surfaces can use these components without changing their current markup. */
function assets(): void
{
    $post = get_post();
    if (! (function_exists('is_account_page') && is_account_page()) && ! ($post instanceof \WP_Post && has_shortcode($post->post_content, 'woocommerce_order_tracking'))) {
        return;
    }
    $file = get_theme_file_path('assets/css/order-status.css');
    wp_enqueue_style('mizzey-order-status', get_theme_file_uri('assets/css/order-status.css'), ['mizzey-components'], is_file($file) ? (string) filemtime($file) : null);
}
add_action('wp_enqueue_scripts', __NAMESPACE__ . '\\assets');
