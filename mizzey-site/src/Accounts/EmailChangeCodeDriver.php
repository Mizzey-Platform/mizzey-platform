<?php
/** @package MizzeySite */
declare(strict_types=1);
namespace MizzeySite\Accounts;
defined('ABSPATH') || exit;

/** Email changes are bound only to the authenticated account, never a request's user id (068 FR-007). */
final class EmailChangeCodeDriver implements CodeDriver
{
    private const STATE = '_mizzey_email_code_view';
    public static function reset(): void { delete_user_meta(get_current_user_id(), self::STATE); }
    public function step(): ?array
    {
        $id = get_current_user_id();
        if ($id <= 0) { return null; }
        $change = EmailChange::record($id);
        if (null === $change) { return null; }
        $view = get_user_meta($id, self::STATE, true);
        $view = is_array($view) && ($view['email'] ?? '') === $change['email'] ? $view : [];
        // A code the limits held back (the wait, the address or network limit) is a waiting step, as sign-up shows it:
        // the step with its wait, never "expired".
        $at = (int) ($change['code']['sent'] ?? 0);
        $at = $at > 0 ? $at : ($change['at'] > 0 ? $change['at'] : EmailCode::now());
        // `change`: the waiting request's id. Its code form carries it, and a form for a request since replaced or ended
        // confirms, resends and cancels nothing.
        return $view + ['email' => $change['email'], 'code' => $change['code'], 'owned' => true,
            'at' => $at, 'return' => '', 'kept' => [], 'change' => $change['id']];
    }
    public function keep(array $step): void
    {
        update_user_meta(get_current_user_id(), self::STATE, array_intersect_key($step, array_flip(['email', 'at', 'notice', 'gone'])));
    }
    public function send(array $step): void { EmailChange::resend(get_current_user_id(), self::change($step)); }
    public function verify(array $step, string $input): CodeOutcome
    {
        return EmailChange::confirm(get_current_user_id(), $input, self::change($step));
    }
    /** Ends the request the step names; a request replaced meanwhile, or a confirmation still running, is left as it is. */
    public function cancel(array $step): void
    {
        if (! EmailChange::cancel(get_current_user_id(), self::change($step))) {
            return;
        }
        self::reset();
        wp_safe_redirect($this->url($step));
        exit;
    }
    public function finish(array $step, CodeOutcome $outcome): void
    {
        self::reset();
        Profile::success(CodeOutcome::CONFIRMED === $outcome->status ? 'email' : 'email_refused');
        wp_safe_redirect($this->url($step));
        exit;
    }
    public function url(array $step): string { return wc_get_account_endpoint_url('edit-account'); }
    private static function change(array $step): ?string
    {
        $change = $step['change'] ?? '';

        return is_string($change) && '' !== $change ? $change : null;
    }
}
