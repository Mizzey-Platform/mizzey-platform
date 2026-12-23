<?php
/**
 * What a run of t108 that was ended half way leaves on a test site, and its removal.
 *
 * A scenario removes its fixtures when it finishes; one ended from outside (a time limit, a closed terminal) never gets
 * there. t108's are felt by the scenarios after it: its menu holds the slug the header reads, so the header shows its
 * links and no category chips, and its long store name makes the footer's logo row wrap. So t108 records the store's name
 * and logo before it changes them, and calls sweep_t108_leftovers() before it starts; a reset of a test site may too.
 *
 * Only what carries t108's own tag at the start of its name is touched. Not while another t108 runs on the same site.
 *
 *     wp eval 'require "<this file>"; print_r( MizzeySite\Tests\Integration\sweep_t108_leftovers( true ) );'
 *
 * lists what would go and changes nothing; without `true` it removes it.
 *
 * @package MizzeySite\Tests\Integration
 */

namespace MizzeySite\Tests\Integration;

const T108_TAG      = '/^s2-[a-z0-9]{5}(?=[ -]|$)/';
const T108_IDENTITY = 'mizzey_test_t108_identity';

function is_t108_leftover( string $name ): bool {
	return 1 === preg_match( T108_TAG, $name );
}

/** Record the store's name and logo before t108 changes them. A record already there is of an unfinished run: it stays. */
function t108_keep_identity(): void {
	if ( ! is_array( get_option( T108_IDENTITY ) ) ) {
		update_option( T108_IDENTITY, array( 'mod' => get_theme_mod( 'custom_logo' ), 'option' => get_option( 'site_logo' ), 'name' => get_option( 'blogname' ) ) );
	}
}

/** Put the store's name and logo back. True when there was something to put back. */
function t108_restore_identity(): bool {
	$kept = get_option( T108_IDENTITY );
	if ( is_array( $kept ) ) {
		false === $kept['mod'] ? remove_theme_mod( 'custom_logo' ) : set_theme_mod( 'custom_logo', $kept['mod'] );
		false === $kept['option'] ? delete_option( 'site_logo' ) : update_option( 'site_logo', $kept['option'] );
		update_option( 'blogname', $kept['name'] );
		delete_option( T108_IDENTITY );
		return true;
	}
	if ( is_t108_leftover( (string) get_option( 'blogname' ) ) ) {
		// Left by a run from before the record was kept.
		update_option( 'blogname', 'Mizzey' );
		return true;
	}
	return false;
}

/**
 * Remove what earlier, unfinished runs of t108 left: the store's name, menus, page, products, terms and customer.
 *
 * @param bool $dry Only say what would go.
 * @return string[] What went (or would go), one line each.
 */
function sweep_t108_leftovers( bool $dry = false ): array {
	global $wpdb;
	$said = array();
	if ( is_array( get_option( T108_IDENTITY ) ) || is_t108_leftover( (string) get_option( 'blogname' ) ) ) {
		$said[] = 'store name: ' . get_option( 'blogname' );
		if ( ! $dry ) {
			t108_restore_identity();
		}
	}

	// Read from the tables: WPML would answer in one language only.
	$posts = $wpdb->get_results( "SELECT ID, post_type, post_title FROM {$wpdb->posts} WHERE post_title LIKE 's2-%' AND post_type IN ('wp_navigation', 'page', 'product') ORDER BY ID DESC" );
	foreach ( $posts as $post ) {
		if ( ! is_t108_leftover( $post->post_title ) ) {
			continue;
		}
		$said[] = "{$post->post_type} {$post->ID}: {$post->post_title}";
		// A translation may have gone with its original.
		if ( $dry || null === get_post( (int) $post->ID ) ) {
			continue;
		}
		$product = 'product' === $post->post_type ? wc_get_product( (int) $post->ID ) : null;
		$product ? $product->delete( true ) : wp_delete_post( (int) $post->ID, true );
	}

	// Children before parents, each deleted in its own language, as t108 does.
	$terms = $wpdb->get_results( "SELECT t.term_id, t.name, tt.taxonomy, tt.term_taxonomy_id FROM {$wpdb->terms} t JOIN {$wpdb->term_taxonomy} tt ON tt.term_id = t.term_id WHERE t.name LIKE 's2-%' AND tt.taxonomy IN ('product_cat', 'product_collection', 'product_brand') ORDER BY t.term_id DESC" );
	$current = apply_filters( 'wpml_current_language', null );
	foreach ( $terms as $term ) {
		if ( ! is_t108_leftover( $term->name ) ) {
			continue;
		}
		$said[] = "{$term->taxonomy} {$term->term_id}: {$term->name}";
		if ( $dry ) {
			continue;
		}
		$language = apply_filters( 'wpml_element_language_code', null, array( 'element_id' => (int) $term->term_taxonomy_id, 'element_type' => $term->taxonomy ) );
		do_action( 'wpml_switch_language', $language ? $language : $current );
		wp_delete_term( (int) $term->term_id, $term->taxonomy );
	}
	do_action( 'wpml_switch_language', $current );

	$users = $wpdb->get_results( "SELECT ID, user_login FROM {$wpdb->users} WHERE user_login LIKE 's2-%-customer'" );
	foreach ( $users as $user ) {
		if ( ! is_t108_leftover( $user->user_login ) || (int) $user->ID <= 1 ) {
			continue;
		}
		$said[] = "user {$user->ID}: {$user->user_login}";
		if ( ! $dry ) {
			require_once ABSPATH . 'wp-admin/includes/user.php';
			wp_delete_user( (int) $user->ID );
		}
	}

	return $said;
}
