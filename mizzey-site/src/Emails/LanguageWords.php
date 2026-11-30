<?php

/**
 * @package MizzeySite
 */

declare(strict_types=1);

namespace MizzeySite\Emails;

use MizzeySite\StoreWords\StoreWords;

defined('ABSPATH') || exit;

/**
 * The subject and the heading staff set for one of the store's own emails, one for each language: WooCommerce's fields
 * are the English, and an Arabic one stands under each.
 *
 * The measured gap. WooCommerce Multilingual translates these two fields of WooCommerce's own emails (a language choice
 * on each email's screen, and its strings in WPML), and of any other only when its string is registered, which its
 * screens do not do for these three. The sign-up welcome has no order, and there it translates nothing at all. So the
 * English words went out in the Arabic email.
 *
 * In an Arabic email: the Arabic field, then a WPML translation of the English one, then the shipped Arabic; never the
 * English words.
 *
 * Register ids: SSC-01, HOME-09, NOTF-04. See specs/066-stage-2-shop-front.
 */
trait LanguageWords
{
    public function init_form_fields()
    {
        parent::init_form_fields();
        $fields = [];
        foreach ((array) $this->form_fields as $key => $field) {
            if ($key === 'subject' || $key === 'heading') {
                $field['title'] = $key === 'subject' ? __('Subject (English)', 'mizzey-site') : __('Heading (English)', 'mizzey-site');
            }
            $fields[$key] = $field;
            if ($key === 'subject' || $key === 'heading') {
                $fields["mizzey_{$key}_ar"] = [
                    'title'             => $key === 'subject' ? __('Subject (Arabic)', 'mizzey-site') : __('Heading (Arabic)', 'mizzey-site'),
                    'type'              => 'text',
                    'default'           => '',
                    'desc_tip'          => true,
                    'description'       => __('For the customers who read the shop in Arabic. Empty: the shipped Arabic words.', 'mizzey-site'),
                    'custom_attributes' => ['dir' => 'rtl', 'lang' => 'ar'],
                ];
            }
        }
        $this->form_fields = $fields;
    }

    /** The words staff set for the language of the moment, or null for the default ones. $part is subject or heading. */
    private function ownWords(string $part): ?string
    {
        $english = trim((string) ($this->settings[$part] ?? ''));
        $arabic  = trim((string) ($this->settings["mizzey_{$part}_ar"] ?? ''));
        $in      = StoreWords::language();
        if ($in === 'ar' && $arabic !== '') {
            return (string) apply_filters("woocommerce_email_{$part}_{$this->id}", $this->format_string($arabic), $this->object, $this);
        }
        if ($english === '') {
            return null;
        }
        // WooCommerce's own path, where WooCommerce Multilingual translates what it knows.
        $words = (string) ($part === 'subject' ? parent::get_subject() : parent::get_heading());

        return $in === 'ar' && $words === (string) apply_filters("woocommerce_email_{$part}_{$this->id}", $this->format_string($english), $this->object, $this) ? null : $words;
    }
}
