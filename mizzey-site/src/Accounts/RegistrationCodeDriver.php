<?php
/** @package MizzeySite */
declare(strict_types=1);
namespace MizzeySite\Accounts;
defined('ABSPATH') || exit;

/** Registration keeps its browser-bound hold, return address and confirmed moment (068 slice 4). */
final class RegistrationCodeDriver implements CodeDriver
{
    public function step(): ?array
    {
        $step = CodeStep::step();
        if (null === $step) { return null; }
        $hold = PendingRegistration::held($step['email']);
        $owned = is_array($hold) && is_string($hold['token'] ?? null) && hash_equals($hold['token'], hash('sha256', $step['token']));
        return $step + ['owned' => $owned, 'code' => $owned ? ($hold['code'] ?? null) : null];
    }
    public function keep(array $step): void
    {
        unset($step['code'], $step['owned']);
        CodeStep::keep($step);
    }
    public function send(array $step): void { PendingRegistration::resend($step['email'], $step['token']); }
    public function verify(array $step, string $input): CodeOutcome
    {
        CodeStep::clear();
        return PendingRegistration::confirm($step['email'], $step['token'], $input);
    }
    public function cancel(array $step): void
    {
        PendingRegistration::cancel($step['email'], $step['token']);
        CodeStep::clear();
        CodeStep::keepValues($step['kept']);
        wp_safe_redirect(CodeStep::formUrl($step['return']));
        exit;
    }
    public function finish(array $step, CodeOutcome $outcome): void
    {
        if (CodeOutcome::CONFIRMED === $outcome->status) {
            update_user_meta($outcome->userId, CodeStep::META, array_filter(['return' => $outcome->returnTo,
                'until' => EmailCode::now() + CodeStep::SHOW, 'notice' => $outcome->notice], static fn ($value): bool => '' !== $value));
            wp_safe_redirect(wc_get_page_permalink('myaccount'));
        } else {
            wc_add_notice(CodeStep::refusal($outcome->error, $step['email']), 'error');
            CodeStep::keepValues($step['kept']);
            wp_safe_redirect(CodeStep::formUrl($step['return']));
        }
        exit;
    }
    public function url(array $step): string { return CodeStep::url($step['return']); }
}
