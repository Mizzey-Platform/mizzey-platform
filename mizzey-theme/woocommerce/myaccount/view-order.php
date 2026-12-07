<?php
/**
 * The native view-order endpoint, presented as ac-order-detail (specs/069 slice 4).
 * Replaces the default order table and its duplicate tracking block with the board's complete breakdown.
 *
 * @package MizzeySite
 * @version 3.0.0
 */

defined('ABSPATH') || exit;

// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the renderer escapes every order field.
echo \MizzeySite\Theme\AccountOrder\page($order);
