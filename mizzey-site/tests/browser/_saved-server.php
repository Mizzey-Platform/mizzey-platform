<?php
/**
 * SavedForLater's own code answering without WordPress or a database, for save-for-later-unit.cjs and
 * tools/tests/test_saved_for_later.py. Run: php _saved-server.php options|places|say|unsure|trim [ar] [name]
 */

declare(strict_types=1);

namespace MizzeySite\Wishlist {
	/** The option as kept, which is all labels() asks of the real class here. */
	final class Wishlist {
		public static function option( string $key, mixed $kept, int $parent ): string {
			return (string) $kept;
		}
	}
}

namespace {
	define( 'ABSPATH', __DIR__ );
	define( 'DAY_IN_SECONDS', 86400 );
	class WP_Term {
		public function __construct( public string $name ) {}
	}
	class T_Session {
		public array $kept = array();
		public function get( string $key ): mixed {
			return $this->kept[ $key ] ?? null;
		}
		public function set( string $key, mixed $value ): void {
			$this->kept[ $key ] = $value;
		}
	}
	$GLOBALS['t_session'] = new T_Session();
	$ar                   = 'ar' === ( $argv[2] ?? '' );
	function WC(): object {
		return (object) array( 'session' => $GLOBALS['t_session'], 'cart' => null );
	}
	function __( string $text, string $domain = '' ): string {
		return $text;
	}
	function is_rtl(): bool {
		return $GLOBALS['ar'];
	}
	function taxonomy_exists( string $name ): bool {
		return 'pa_colour' === $name;
	}
	function get_term_by( string $by, string $value, string $name ): WP_Term {
		return new WP_Term( $GLOBALS['ar'] ? 'أسود' : 'Black' );
	}
	function wc_get_product( int $id ): false {
		return false;
	}
	function wc_attribute_label( string $name, mixed $product = '' ): string {
		return array( 'pa_colour' => $GLOBALS['ar'] ? 'اللون' : 'Colour', 'size' => $GLOBALS['ar'] ? 'المقاس' : 'Size' )[ $name ];
	}
	/** A product, as far as a sentence that names it asks. */
	class WC_Product {
		public function __construct( private string $name ) {}
		public function get_name(): string {
			return $this->name;
		}
	}
	/** The saves' table, newest first, for SavedStore's own trim. */
	class T_Table {
		public string $prefix = 'wp_';
		public function __construct( public array $ids ) {}
		public function prepare( string $sql, mixed ...$args ): string {
			return $sql;
		}
		public function get_results( string $sql, string $as ): array {
			return array_map( static fn ( int $id ): array => array( 'id' => (string) $id ), $this->ids );
		}
		public function delete( string $table, array $where ): int {
			$left = array_values( array_diff( $this->ids, array( $where['id'] ) ) );
			$gone = count( $this->ids ) - count( $left );
			$this->ids = $left;
			return $gone;
		}
	}
	define( 'ARRAY_A', 'ARRAY_A' );
	require dirname( __DIR__, 2 ) . '/src/Cart/SavedForLater.php';
	require dirname( __DIR__, 2 ) . '/src/Cart/SavedStore.php';

	$call = static fn ( string $name, mixed ...$args ): mixed => ( new ReflectionMethod( MizzeySite\Cart\SavedForLater::class, $name ) )->invoke( null, ...$args );
	if ( 'options' === $argv[1] ) {
		$row = array( 'attributes' => json_encode( array( 'attribute_pa_colour' => 'black', 'attribute_size' => '72 strips' ) ) );
		echo json_encode( $call( 'labels', $row, 7 ) );
	} elseif ( 'say' === $argv[1] ) {
		echo json_encode( $call( 'isolate', $argv[3] ?? 'Dove سائل' ) );
	} elseif ( 'unsure' === $argv[1] ) {
		echo json_encode( $call( 'unconfirmed', new WC_Product( $argv[3] ) ) );
	} elseif ( 'trim' === $argv[1] ) {
		// [the saves newest first, the most kept, the one just brought back]: how many went and which stay.
		$out = array();
		foreach ( json_decode( (string) file_get_contents( 'php://stdin' ), true ) as [ $ids, $most, $back ] ) {
			$GLOBALS['wpdb'] = new T_Table( $ids );
			$dropped         = MizzeySite\Cart\SavedStore::trim( array( 'type' => 'account', 'id' => '7' ), $most, $back );
			$out[]           = array( $dropped, $GLOBALS['wpdb']->ids );
		}
		echo json_encode( $out );
	} else {
		// Lines saved from a cart, then undone, in each order the list names: [cart, saved in turn ("+a": added again), undone in turn, added meanwhile].
		$out = array();
		foreach ( json_decode( (string) file_get_contents( 'php://stdin' ), true ) as [ $keys, $saves, $undos, $added ] ) {
			$GLOBALS['t_session']->kept = array();
			$cart                       = array_fill_keys( $keys, array( 'quantity' => 1 ) );
			foreach ( $saves as $key ) {
				if ( '+' === $key[0] ) {
					$cart[ $key[1] ] = array( 'quantity' => 1 );
					continue;
				}
				$call( 'remember', ord( $key ), $key, array_keys( $cart ) );
				unset( $cart[ $key ] );
			}
			foreach ( array_merge( $added, $undos ) as $key ) {
				$cart[ $key ] = array( 'quantity' => 1 );
				if ( in_array( $key, $undos, true ) ) {
					$place = $GLOBALS['t_session']->get( 'mizzey_saved_places' )[ ord( $key ) ];
					$cart  = $call( 'place', $cart, $key, $place['before'] );
				}
			}
			$out[] = implode( '', array_keys( $cart ) );
		}
		echo json_encode( $out );
	}
}
