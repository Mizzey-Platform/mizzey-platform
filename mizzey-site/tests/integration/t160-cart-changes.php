<?php
/** Spec 072 slice 2. Run through run.py --only t160 on the disposable local site. */
namespace MizzeySite\Tests\Integration;

use MizzeySite\Cart\CartLimits;
use MizzeySite\Cart\PopularNow;
use MizzeySite\Promotions\AutomaticPromotions;
use MizzeySite\Promotions\PromotionSettings;
use MizzeySite\Stock\FixtureStockSource;
use MizzeySite\Security\WindowCounter;

require_once __DIR__ . '/_bootstrap.php';
require_once __DIR__ . '/_sign_in.php';

run(
	new Scenario( 't160-cart-changes', '072 A9 A10 E1 to E6, FR-003: the cart changes without navigating' ),
	static function ( Scenario $s ): bool {
		global $sitepress;
		if ( 'mizzey.local' !== wp_parse_url( home_url(), PHP_URL_HOST ) ) {
			throw new \RuntimeException( 'The browser fixtures require mizzey.local.' );
		}
		sign_in_options( $s, array( FixtureStockSource::OPTION => 'yes' ) );
		$tag = 't160-' . wp_rand( 100000, 999999 );
		do_action( 'wpml_switch_language', 'en' );
		$first = $s->simple_product( "$tag Serum", '300', null );
		$next  = $s->simple_product( "$tag Candle", '200', null );
		$extra = $s->simple_product( "$tag Oil", '150', null );
		$popular = $s->simple_product( "$tag Balm", '100', null );
		$first->set_upsell_ids( array( $extra->get_id() ) );
		$first->save();
		// SF1: the empty cart shows Popular now, as a fresh load does.
		sign_in_options( $s, array( PopularNow::OPTION => array( $popular->get_id() ) ) );
		$plan = array();
		foreach ( array( 'first' => array( $first, 'سيروم' ), 'next' => array( $next, 'شمعة' ), 'extra' => array( $extra, 'زيت' ), 'popular' => array( $popular, 'بلسم' ) ) as $key => [ $product, $name ] ) {
			$id = $product->get_id();
			$sitepress->make_duplicate( $id, 'ar' );
			$ar = (int) apply_filters( 'wpml_object_id', $id, 'product', false, 'ar' );
			$s->track_post( $ar );
			wp_update_post( array( 'ID' => $ar, 'post_title' => "$tag $name" ) );
			$plan['en'][ $key ] = $id;
			$plan['ar'][ $key ] = $ar;
		}
		foreach ( array( 'ar', 'en' ) as $lang ) {
			do_action( 'wpml_switch_language', $lang );
			$plan[ $lang ]['cart'] = wc_get_cart_url();
			$plan[ $lang ]['rest'] = rest_url( 'wc/store/v1/cart' );
			// B1: a page view between a removal and its Undo.
			$plan[ $lang ]['product'] = get_permalink( $plan[ $lang ]['next'] );
		}
		// Slice 3: the codes of this run (C2 to C5), deleted when it finishes.
		$gift    = $s->simple_product( "$tag Gift", '120', null );
		$coupons = array();
		$coupon  = static function ( string $name, array $props ) use ( &$coupons, $tag ): string {
			$item = new \WC_Coupon();
			// The code's own props win over the defaults (the automatic offer is a product discount on the gift).
			$item->set_props( $props + array( 'code' => "$tag-$name", 'discount_type' => 'fixed_cart', 'amount' => 100 ) );
			$coupons[] = $item->save();
			return wc_strtoupper( "$tag-$name" );
		};
		$codes = array(
			'ok'      => $coupon( 'ok', array() ),
			'expired' => $coupon( 'expired', array( 'date_expires' => time() - DAY_IN_SECONDS ) ),
			'items'   => $coupon( 'items', array( 'product_ids' => array( $popular->get_id() ) ) ),
			'used'    => $coupon( 'used', array( 'usage_limit' => 1, 'usage_count' => 1 ) ),
			'minimum' => $coupon( 'minimum', array( 'minimum_amount' => '100000' ) ),
			'missing' => wc_strtoupper( "$tag-none" ),
		);
		$sitepress->make_duplicate( $gift->get_id(), 'ar' );
		$gift_ar = (int) apply_filters( 'wpml_object_id', $gift->get_id(), 'product', false, 'ar' );
		$s->track_post( $gift_ar );
		// C5: an automatic offer for the gift only, so the other flows keep their totals.
		$auto = $coupon( 'auto', array( 'amount' => 50, 'description' => 'Welcome offer', 'product_ids' => array( $gift->get_id(), $gift_ar ), 'discount_type' => 'fixed_product' ) );
		update_post_meta( wc_get_coupon_id_by_code( $auto ), PromotionSettings::AUTOMATIC, 'yes' );
		AutomaticPromotions::forget();
		$plan['codes'] = $codes;
		$plan['en']['gift'] = $gift->get_id();
		$plan['ar']['gift'] = $gift_ar;
		$file = wp_tempnam( 't160-plan' );
		// Only this run's guest sessions and the local browser's address counters.
		$before = array();
		foreach ( array( '127.0.0.1', '::1' ) as $address ) {
			foreach ( array( 'address' => 60, 'code_address_60' => 60, 'code_address_3600' => 3600 ) as $kind => $length ) {
				$key = CartLimits::key( $kind, $address );
				$before[ $key ] = WindowCounter::read( $key, time(), $length );
				// The run starts with empty address windows (put back when it finishes): attempts left by an earlier run
				// that was stopped before its clean-up would otherwise fill the hour window part way through.
				WindowCounter::forget( $key );
			}
		}
		$s->on_finish( static function () use ( $file, &$out, $before, &$coupons ): void {
			wp_delete_file( $file );
			foreach ( $coupons as $id ) {
				delete_post_meta( $id, PromotionSettings::AUTOMATIC );
				wp_delete_post( $id, true );
			}
			AutomaticPromotions::forget();
			foreach ( $out ?? array() as $line ) {
				if ( preg_match( '/^session (t_[a-zA-Z0-9]+)$/', $line, $m ) ) {
					WC()->session->delete_session( $m[1] );
					WindowCounter::forget( CartLimits::key( 'session', $m[1] ) );
					foreach ( array( 60, 3600 ) as $length ) {
						WindowCounter::forget( CartLimits::key( "code_session_{$length}", $m[1] ) );
					}
				}
			}
			foreach ( $before as $key => $counter ) {
				if ( $counter['count'] && $counter['until'] > time() ) {
					WindowCounter::write( $key, $counter['count'], $counter['until'] );
				} else {
					WindowCounter::forget( $key );
				}
			}
		} );
		file_put_contents( $file, wp_json_encode( $plan ) );
		exec( 'node ' . escapeshellarg( dirname( __DIR__ ) . '/browser/cart-changes.cjs' ) . ' ' . escapeshellarg( $file ) . ' 2>&1', $out, $code );
		foreach ( $out as $line ) {
			if ( ! str_starts_with( $line, 'session ' ) ) {
				$s->note( $line );
			}
		}
		return 0 === $code && in_array( '8 combinations passed', $out, true );
	}
);
