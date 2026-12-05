<?php
/**
 * Frebix UI — the shared admin look for every Frebix plugin. (Class file: loaded by class-frebix-ui.php, newest copy only.)
 * Source of truth: ~/Frebix/lib/frebix-ui/ (tools/sync-ui.php copies it into each plugin as includes/frebix-ui/;
 * never edit the copies). Each plugin also carries its own mark as assets/mark.svg (from ~/Frebix/brand/icons).
 *
 *   One "Frebix" menu holds every Frebix plugin:  $hook = Frebix_UI_V1::add_page( [...] );
 *   The plugin screen prints the shared header:   Frebix_UI_V1::header( $slug, $tabs, $active );
 *   Screens get the body class "fxui-screen", so plugin styles don't depend on the page address.
 *   Branding: filter "fxui_brand" ( [ 'name' => 'Frebix', 'signature' => true ] ) renames the menu and the
 *   "by …" signature, or hides the signature (e.g. on white-labelled client sites).
 *
 * The newest copy wins when several plugins ship it (class name carries the major version).
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'Frebix_UI_V1', false ) ) {

	final class Frebix_UI_V1 {

		const VER  = '1.4.2'; // keep in step with class-frebix-ui.php
		const MENU = 'fxui-plugins'; // shared with renamed copies of this kit (e.g. the Qloudtel one): one menu, not two

		/** Every kit copy on the site shares one list of screens (so one menu and one overview). */
		private static function &pages(): array {
			if ( ! isset( $GLOBALS['fxui_pages'] ) || ! is_array( $GLOBALS['fxui_pages'] ) ) {
				$GLOBALS['fxui_pages'] = array(); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- shared by every Frebix plugin on purpose (one menu, one kit)
			}
			return $GLOBALS['fxui_pages'];
		}
		/** @var array<string,string> hook => slug */
		private static $hooks = array();
		private static $root  = false;
		private static $wired = false;

		/**
		 * Add a plugin screen under the shared Frebix menu. Call from admin_menu.
		 * Keys: slug, title, callback, file (plugin main file), tagline, version, help (URL, optional),
		 * capability (default manage_options), changelog (bool: "What's new" from the Frebix update service).
		 */
		public static function add_page( array $a ): string {
			self::wire();
			self::root();
			$a += array(
				'capability' => 'manage_options',
				'tagline'    => '',
				'version'    => '',
				'help'       => '',
				'changelog'  => true,
			);
			$hook = (string) add_submenu_page( self::MENU, $a['title'], $a['title'], $a['capability'], $a['slug'], $a['callback'] );
			$a['dir']                   = dirname( $a['file'] );
			$a['url']                   = plugin_dir_url( $a['file'] );
			$pages = &self::pages();
			$pages[ $a['slug'] ]        = $a;
			self::$hooks[ $hook ]       = $a['slug'];
			return $hook;
		}

		/**
		 * A further screen of a plugin already added with add_page(): not in the menu, shown as a tab of that plugin
		 * (same header). Keys: slug, of (the main page slug), title, callback, capability.
		 */
		public static function add_subpage( array $a ): string {
			self::wire();
			$a  += array( 'capability' => 'manage_options' );
			$hook = (string) add_submenu_page( '', $a['title'], $a['title'], $a['capability'], $a['slug'], $a['callback'] );
			$pages              = &self::pages();
			$pages[ $a['slug'] ] = array( 'of' => $a['of'], 'title' => $a['title'], 'slug' => $a['slug'] );
			self::$hooks[ $hook ] = $a['slug'];
			// A page outside the menu gets no browser-tab title from WordPress: give it "Tab ‹ Plugin".
			add_action(
				'load-' . $hook,
				static function () use ( $a ) {
					$all              = self::pages();
					$of               = $all[ $a['of'] ]['title'] ?? '';
					$GLOBALS['title'] = ( $of && $of !== $a['title'] ) ? $a['title'] . ' ‹ ' . $of : $a['title']; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- the admin screen title
				}
			);
			return $hook;
		}

		/**
		 * A Frebix plugin that keeps its own screens (or lives in another menu, e.g. a WooCommerce payment method):
		 * shown on the Frebix overview only. Keys: slug, title, file, tagline, version, link (where its card goes).
		 */
		public static function add_card( array $a ): void {
			self::wire();
			$a += array( 'tagline' => '', 'version' => '', 'changelog' => true, 'help' => '' );
			$a['dir']            = dirname( $a['file'] );
			$a['url']            = plugin_dir_url( $a['file'] );
			$pages               = &self::pages();
			$pages[ $a['slug'] ] = $a;
		}

		/** Address of a Frebix screen. */
		public static function url( string $slug, array $args = array() ): string {
			return add_query_arg( array( 'page' => $slug ) + $args, admin_url( 'admin.php' ) );
		}

		/** The plugin's mark (inline SVG, plays its motion once when shown and again on hover). */
		public static function mark( string $slug, int $size = 44 ): string {
			$pages = self::pages();
			$file  = isset( $pages[ $slug ] ) ? $pages[ $slug ]['dir'] . '/assets/mark.svg' : '';
			$svg  = ( $file && is_readable( $file ) ) ? (string) file_get_contents( $file ) : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions
			if ( '' === $svg ) {
				return '';
			}
			return '<span class="fxui-markbox" style="width:' . (int) $size . 'px;height:' . (int) $size . 'px">' . str_replace( 'class="fxui-mark"', 'class="fxui-mark is-playing"', $svg ) . '</span>';
		}

		/**
		 * The shared header: mark, name, one line about the plugin, version, What's new, Help, tabs, "by Frebix".
		 * $tabs: key => [ label, url ]. $active: the current tab key.
		 */
		public static function header( string $slug, array $tabs = array(), string $active = '' ): void {
			$all = self::pages();
			$p   = $all[ $slug ] ?? null;
			if ( $p && isset( $p['of'] ) ) { // a further screen: show its plugin's header
				$slug = $p['of'];
				$p    = $all[ $slug ] ?? null;
			}
			if ( ! $p ) {
				return;
			}
			if ( isset( $_GET['settings-updated'] ) && 'true' === sanitize_key( wp_unslash( $_GET['settings-updated'] ) ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only
				self::toast( __( 'Saved', 'frebix-measurements' ) );
			}
			$links = array();
			if ( $p['changelog'] && current_user_can( 'install_plugins' ) ) {
				$links[] = '<a class="thickbox open-plugin-details-modal" href="' . esc_url( self_admin_url( 'plugin-install.php?tab=plugin-information&plugin=' . rawurlencode( $slug ) . '&section=changelog&TB_iframe=true&width=772&height=640' ) ) . '">' . esc_html__( "What's new", 'frebix-measurements' ) . '</a>';
			}
			if ( $p['help'] ) {
				$links[] = '<a href="' . esc_url( $p['help'] ) . '" target="_blank" rel="noopener">' . esc_html__( 'Help', 'frebix-measurements' ) . '</a>';
			}
			?>
			<?php // WordPress moves admin notices to just after .wp-header-end (else after the first .wrap h1/h2, which can be inside a card); this parks them where the kit keeps them hidden. ?>
			<div class="fxui-notices" hidden><hr class="wp-header-end"></div>
			<header class="fxui-head">
				<div class="fxui-head__top">
					<?php echo wp_kses( self::mark( $slug ), self::kses() ); ?>
					<div class="fxui-head__name">
						<h1><?php echo esc_html( $p['title'] ); ?></h1>
						<?php if ( $p['tagline'] ) : ?><p><?php echo esc_html( $p['tagline'] ); ?></p><?php endif; ?>
					</div>
					<div class="fxui-head__links">
						<?php if ( $p['version'] ) : ?><span class="fxui-chip"><?php echo esc_html( $p['version'] ); ?></span><?php endif; ?>
						<?php echo wp_kses( implode( '', $links ), self::kses() ); ?>
					</div>
				</div>
				<div class="fxui-head__bar">
					<?php if ( $tabs ) : ?>
					<nav class="fxui-tabs" aria-label="<?php echo esc_attr( $p['title'] ); ?>">
						<?php foreach ( $tabs as $key => $tab ) : ?>
							<a href="<?php echo esc_url( $tab[1] ); ?>" class="fxui-tab<?php echo $key === $active ? ' is-active' : ''; ?>"<?php echo $key === $active ? ' aria-current="page"' : ''; ?>><?php echo esc_html( $tab[0] ); ?></a>
						<?php endforeach; ?>
					</nav>
					<?php endif; ?>
					<?php $brand = self::brand(); if ( $brand['signature'] ) : ?>
					<span class="fxui-by"><?php echo esc_html_x( 'by', 'made by', 'frebix-measurements' ); ?> <?php if ( 'Frebix' === $brand['name'] ) : echo wp_kses( self::fmark( 11 ), self::kses() ); ?><b class="screen-reader-text">Frebix</b><?php else : ?><b><?php echo esc_html( $brand['name'] ); ?></b><?php endif; ?></span>
					<?php endif; ?>
				</div>
			</header>
			<?php
		}

		/** Menu name and signature, adjustable by filter (white-label sites). */
		public static function brand(): array {
			$b = apply_filters( 'fxui_brand', array( 'name' => 'Frebix', 'signature' => true ) ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- shared by every Frebix plugin on purpose (one menu, one kit)
			return array(
				'name'      => isset( $b['name'] ) && '' !== trim( (string) $b['name'] ) ? (string) $b['name'] : 'Frebix',
				'signature' => ! empty( $b['signature'] ),
			);
		}

		/** The Frebix wordmark (brand/logo), sized by height, in the current text colour. */
		/**
		 * The markup the kit prints (plugin marks and the Frebix word as SVG, switches, header links), for wp_kses():
		 *   echo wp_kses( Frebix_UI_V1::toggle( … ), Frebix_UI_V1::kses() );
		 */
		public static function kses(): array {
			static $k = null;
			if ( null !== $k ) {
				return $k;
			}
			$base = array( 'class' => true, 'id' => true, 'style' => true, 'role' => true, 'aria-hidden' => true, 'aria-label' => true, 'aria-labelledby' => true, 'title' => true, 'data-*' => true );
			$draw = array( 'fill' => true, 'fill-opacity' => true, 'fill-rule' => true, 'clip-rule' => true, 'stroke' => true, 'stroke-width' => true, 'stroke-linecap' => true, 'stroke-linejoin' => true, 'stroke-opacity' => true, 'stroke-dasharray' => true, 'opacity' => true, 'transform' => true, 'paint-order' => true, 'clip-path' => true, 'mask' => true );
			$k    = array(
				'svg'            => $base + $draw + array( 'xmlns' => true, 'viewbox' => true, 'width' => true, 'height' => true, 'preserveaspectratio' => true, 'focusable' => true ),
				'g'              => $base + $draw,
				'path'           => $base + $draw + array( 'd' => true ),
				'rect'           => $base + $draw + array( 'x' => true, 'y' => true, 'width' => true, 'height' => true, 'rx' => true, 'ry' => true ),
				'circle'         => $base + $draw + array( 'cx' => true, 'cy' => true, 'r' => true ),
				'ellipse'        => $base + $draw + array( 'cx' => true, 'cy' => true, 'rx' => true, 'ry' => true ),
				'line'           => $base + $draw + array( 'x1' => true, 'y1' => true, 'x2' => true, 'y2' => true ),
				'polyline'       => $base + $draw + array( 'points' => true ),
				'polygon'        => $base + $draw + array( 'points' => true ),
				'defs'           => $base,
				'clippath'       => $base + array( 'clippathunits' => true ),
				'mask'           => $base + array( 'maskunits' => true, 'x' => true, 'y' => true, 'width' => true, 'height' => true ),
				'lineargradient' => $base + array( 'x1' => true, 'y1' => true, 'x2' => true, 'y2' => true, 'gradientunits' => true, 'gradienttransform' => true ),
				'stop'           => $base + array( 'offset' => true, 'stop-color' => true, 'stop-opacity' => true ),
				'title'          => $base,
				'span'           => $base,
				'b'              => $base,
				'em'             => $base,
				'label'          => $base + array( 'for' => true ),
				'input'          => $base + array( 'type' => true, 'name' => true, 'value' => true, 'checked' => true, 'disabled' => true ),
				'a'              => $base + array( 'href' => true, 'target' => true, 'rel' => true ),
			);
			return $k;
		}

		private static function fmark( int $h, string $fill = 'currentColor' ): string {
			$w = (int) round( $h * 3.4520 );
			return '<svg class="fxui-f" width="' . $w . '" height="' . $h . '" viewBox="3.0 -73.5 258.9 75.0" aria-hidden="true"><path fill="' . esc_attr( $fill ) . '" d="M11.5 0.0V-53.8Q11.5 -55.8 11.6 -58.4Q11.7 -61.0 12.4 -63.7Q13.1 -66.3 15.1 -68.5Q17.6 -71.3 20.5 -72.3Q23.4 -73.3 26.2 -73.4Q28.9 -73.5 30.9 -73.5H37.6V-62.5H31.4Q28.2 -62.5 26.6 -60.8Q25.1 -59.2 25.1 -57.0V0.0ZM3.0 -43.5V-54.0H37.6V-43.5ZM40.6 0.0V-54.0H52.6V-40.8L51.3 -42.5Q52.3 -45.3 54.1 -47.6Q55.8 -49.9 58.4 -51.4Q60.3 -52.6 62.6 -53.2Q64.9 -53.9 67.4 -54.1Q69.8 -54.3 72.3 -54.0V-41.3Q70.0 -42.0 67.0 -41.7Q64.1 -41.5 61.7 -40.4Q59.3 -39.3 57.6 -37.4Q56.0 -35.6 55.1 -33.1Q54.3 -30.7 54.3 -27.6V0.0ZM100.9 1.5Q92.6 1.5 86.2 -2.0Q79.9 -5.6 76.3 -11.9Q72.8 -18.2 72.8 -26.3Q72.8 -35.1 76.3 -41.7Q79.8 -48.2 85.9 -51.8Q92.1 -55.5 100.1 -55.5Q108.6 -55.5 114.5 -51.5Q120.5 -47.5 123.3 -40.2Q126.2 -33.0 125.3 -23.2H111.9V-28.2Q111.9 -36.4 109.2 -40.0Q106.6 -43.7 100.7 -43.7Q93.7 -43.7 90.4 -39.4Q87.2 -35.2 87.2 -27.0Q87.2 -19.4 90.4 -15.3Q93.7 -11.2 100.1 -11.2Q104.1 -11.2 106.9 -12.9Q109.8 -14.7 111.3 -18.0L124.9 -14.1Q121.8 -6.7 115.2 -2.6Q108.7 1.5 100.9 1.5ZM83.0 -23.2V-33.3H118.8V-23.2ZM158.1 1.5Q150.0 1.5 144.6 -2.2Q139.2 -6.0 136.5 -12.4Q133.8 -18.9 133.8 -27.0Q133.8 -35.1 136.5 -41.5Q139.2 -48.0 144.4 -51.7Q149.7 -55.5 157.4 -55.5Q165.1 -55.5 170.9 -51.8Q176.6 -48.1 179.8 -41.6Q183.0 -35.2 183.0 -27.0Q183.0 -18.9 179.8 -12.4Q176.7 -6.0 171.1 -2.2Q165.5 1.5 158.1 1.5ZM131.5 0.0V-72.0H145.2V-37.0H143.5V0.0ZM155.9 -10.6Q160.3 -10.6 163.1 -12.8Q165.9 -15.0 167.2 -18.7Q168.6 -22.4 168.6 -27.0Q168.6 -31.5 167.2 -35.2Q165.8 -38.9 162.8 -41.1Q159.9 -43.4 155.4 -43.4Q151.1 -43.4 148.5 -41.3Q145.9 -39.3 144.7 -35.6Q143.5 -31.9 143.5 -27.0Q143.5 -22.1 144.7 -18.4Q145.9 -14.7 148.6 -12.6Q151.3 -10.6 155.9 -10.6ZM190.0 -61.5V-73.5H203.6V-61.5ZM190.0 0.0V-54.0H203.6V0.0ZM207.6 0.0 226.9 -27.3 208.0 -54.0H224.0L234.8 -38.0L245.4 -54.0H261.4L242.5 -27.3L261.9 0.0H245.9L234.8 -16.6L223.6 0.0Z"/></svg>';
		}

		/* -------------------------------------------------------------------- */

		private static function wire(): void {
			if ( self::$wired ) {
				return;
			}
			self::$wired = true;
			add_filter( 'admin_body_class', array( __CLASS__, 'body_class' ) );
			add_filter( 'parent_file', array( __CLASS__, 'parent_file' ) );
			add_filter( 'submenu_file', array( __CLASS__, 'submenu_file' ) );
			add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		}

		/** The shared "Frebix" menu with an overview of every installed Frebix plugin. */
		private static function root(): void {
			if ( self::$root ) {
				return;
			}
			self::$root = true;
			if ( ! empty( $GLOBALS['admin_page_hooks'][ self::MENU ] ) ) {
				// Another copy of the kit already made the menu: only learn its page hook.
				self::$hooks[ get_plugin_page_hookname( self::MENU, '' ) ] = self::MENU;
				return;
			}
			$icon = 'data:image/svg+xml;base64,' . base64_encode( '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 64 64"><path fill="black" d="M14.6 0.0H49.2C57.4 0.0 64.0 6.5 64.0 14.6V22.9Q61.9 22.2 59.5 22.2Q55.5 22.2 52.5 24.0Q49.4 25.8 47.6 29.1Q45.9 32.4 45.9 36.8Q45.9 40.8 47.7 44.0Q49.5 47.1 52.6 48.9Q55.8 50.7 59.9 50.7Q62.0 50.7 63.9 50.1C63.5 57.8 57.1 64.0 49.2 64.0H14.6C6.5 64.0 0.0 57.4 0.0 49.2V14.6C0.0 6.5 6.5 0.0 14.6 0.0ZM15.3 49.9H22.1V28.2H28.3V23.0H22.1V21.5Q22.1 20.3 22.9 19.5Q23.6 18.7 25.2 18.7H28.3V13.2H25.0Q24.0 13.2 22.6 13.3Q21.3 13.3 19.8 13.8Q18.3 14.3 17.1 15.7Q16.1 16.8 15.8 18.1Q15.4 19.4 15.3 20.7Q15.3 22.0 15.3 23.0H11.0V28.2H15.3ZM29.8 49.9H36.7V36.1Q36.7 34.6 37.1 33.4Q37.5 32.1 38.3 31.2Q39.2 30.3 40.4 29.8Q41.5 29.2 43.0 29.1Q44.5 29.0 45.6 29.3V23.0Q44.4 22.8 43.2 22.9Q42.0 23.0 40.8 23.3Q39.7 23.7 38.7 24.3Q37.4 25.0 36.6 26.2Q36.1 26.7 35.8 27.3V23.0H29.8ZM64.0 38.3V42.7Q63.5 43.1 62.9 43.5Q61.5 44.3 59.5 44.3Q56.4 44.3 54.7 42.3Q53.5 40.8 53.2 38.3H64.0ZM64.0 29.7V33.3H53.4Q53.8 31.4 54.7 30.2Q56.4 28.1 59.8 28.1Q62.6 28.1 64.0 29.7Z"/></svg>' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions
			$name = self::brand()['name'];
			$hook = (string) add_menu_page( $name, $name, 'manage_options', self::MENU, array( __CLASS__, 'overview' ), 'Frebix' === $name ? $icon : 'dashicons-screenoptions', 58.7 );
			add_submenu_page( self::MENU, $name, __( 'Overview', 'frebix-measurements' ), 'manage_options', self::MENU, array( __CLASS__, 'overview' ) );
			self::$hooks[ $hook ] = self::MENU;
		}

		/** Further screens keep their plugin highlighted in the menu. */
		public static function parent_file( $file ) {
			$p = self::current();
			return ( $p && isset( $p['of'] ) ) ? self::MENU : $file;
		}

		public static function submenu_file( $file ) {
			$p = self::current();
			return ( $p && isset( $p['of'] ) ) ? $p['of'] : $file;
		}

		private static function current(): ?array {
			$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return '' !== $page ? ( self::pages()[ $page ] ?? null ) : null;
		}

		public static function body_class( $classes ) {
			$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
			if ( $screen && isset( self::$hooks[ $screen->id ] ) ) {
				$classes .= ' fxui-screen';
			}
			return $classes;
		}

		public static function assets( $hook ): void {
			$pages = self::pages();
			if ( ! isset( self::$hooks[ $hook ] ) || ! $pages ) {
				return;
			}
			$base = plugin_dir_url( __FILE__ ); // the copy that won (newest), so CSS/JS match this class
			wp_enqueue_style( 'frebix-ui', $base . 'frebix-ui.css', array(), self::VER );
			wp_enqueue_script( 'frebix-ui', $base . 'frebix-ui.js', array(), self::VER, true );
			add_thickbox();
		}

		/** A short message at the top right that hides itself ("Saved", "Rule removed"). $bad = an error. */
		public static function toast( string $text, bool $bad = false ): void {
			echo '<div class="fxui-toast' . ( $bad ? ' is-bad' : '' ) . '" role="' . ( $bad ? 'alert' : 'status' ) . '">' . esc_html( $text ) . '</div>';
		}

		/** The save bar for a <form data-fxui-form>: hidden until something in the form changes. */
		public static function savebar( string $save = '', string $discard = '' ): void {
			$save    = $save ?: __( 'Save changes', 'frebix-measurements' );
			$discard = $discard ?: __( 'Discard', 'frebix-measurements' );
			echo '<div class="fxui-savebar" role="region" aria-label="' . esc_attr__( 'Unsaved changes', 'frebix-measurements' ) . '"><span class="fxui-savebar__dot" aria-hidden="true"></span><span>'
				. esc_html__( 'You have unsaved changes', 'frebix-measurements' ) . '</span><span class="fxui-savebar__end"><button type="reset" class="button">' . esc_html( $discard )
				. '</button><button type="submit" class="button button-primary">' . esc_html( $save ) . '</button></span></div>';
		}

		/** A switch (checkbox). $attrs: extra attributes, e.g. [ 'disabled' => true ]. */
		public static function toggle( string $name, bool $on, array $attrs = array(), string $value = 'yes' ): string {
			$extra = '';
			foreach ( $attrs as $k => $v ) {
				if ( true === $v ) {
					$extra .= ' ' . esc_attr( $k );
				} elseif ( false !== $v && null !== $v ) {
					$extra .= ' ' . esc_attr( $k ) . '="' . esc_attr( (string) $v ) . '"';
				}
			}
			return '<label class="fxui-switch"><input type="checkbox" name="' . esc_attr( $name ) . '" value="' . esc_attr( $value ) . '"' . ( $on ? ' checked' : '' ) . $extra . '><span></span></label>';
		}


		/**
		 * Frebix → Overview, a home for the site's Frebix plugins: a summary, what needs you, each plugin with its
		 * state, what else Frebix makes (Frebix-branded sites only) and where to get help.
		 *
		 * Plugins can add to it:
		 *   filter fxui_needs ( [] ): items [ 'slug' => kit page, 'title' => 'Hubtel Payments needs your keys',
		 *                             'text' => 'before customers can pay.', 'action' => 'Add keys', 'url' => … ]
		 *   filter fxui_card ( $page, $slug ): e.g. 'badge' => [ label, icons ] (Frebix Panel lists its add-ons).
		 */
		public static function overview(): void {
			$brand   = self::brand();
			$frebix  = 'Frebix' === $brand['name'];
			$updates = get_site_transient( 'update_plugins' );
			$updates = is_object( $updates ) && ! empty( $updates->response ) ? (array) $updates->response : array();

			$cards = array();
			$needs = array();
			$ups   = 0;
			foreach ( self::pages() as $slug => $p ) {
				if ( isset( $p['of'] ) ) {
					continue;
				}
				/** Filters one overview card (see above). */
				$p      = (array) apply_filters( 'fxui_card', $p, $slug ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- shared by every Frebix plugin on purpose (one menu, one kit)
				$folder = isset( $p['file'] ) ? basename( dirname( $p['file'] ) ) : '';
				$base   = isset( $p['file'] ) ? plugin_basename( $p['file'] ) : '';
				$p['update'] = isset( $updates[ $base ]->new_version ) ? (string) $updates[ $base ]->new_version : '';
				$ups        += '' !== $p['update'] ? 1 : 0;
				$cards[ $slug ] = $p;
			}
			/** Things a plugin needs the site owner to do (see above). */
			foreach ( (array) apply_filters( 'fxui_needs', array() ) as $n ) { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- shared by every Frebix plugin on purpose (one menu, one kit)
				if ( is_array( $n ) && ! empty( $n['title'] ) ) {
					$needs[] = $n + array( 'slug' => '', 'text' => '', 'action' => '', 'url' => '' );
				}
			}
			$need_of = array();
			foreach ( $needs as $n ) {
				if ( '' !== $n['slug'] && ! isset( $need_of[ $n['slug'] ] ) ) {
					$need_of[ $n['slug'] ] = $n;
				}
			}

			$count = count( $cards );
			$facts = array(
				/* translators: %d: number of plugins */
				sprintf( _n( '%d plugin on this site', '%d plugins on this site', $count, 'frebix-measurements' ), $count ),
			);
			if ( $ups ) {
				/* translators: %d: number of updates */
				$facts[] = sprintf( _n( '%d update ready', '%d updates ready', $ups, 'frebix-measurements' ), $ups );
			}
			$title = $needs
				/* translators: %d: number of things */
				? sprintf( _n( '%d thing needs you', '%d things need you', count( $needs ), 'frebix-measurements' ), count( $needs ) )
				: ( $count ? __( 'Your plugins are in good shape', 'frebix-measurements' ) : __( 'No plugins here yet', 'frebix-measurements' ) );
			?>
			<div class="fxui fxui-home">
				<header class="fxui-head fxui-home__head">
					<div class="fxui-home__hero">
						<div class="fxui-home__sum">
							<span class="fxui-home__kick"><?php if ( $frebix ) : echo wp_kses( self::fmark( 15 ), self::kses() ); ?><span class="screen-reader-text"><?php echo esc_html( $brand['name'] ); ?></span><?php else : echo esc_html( $brand['name'] ); endif; ?></span>
							<h1><?php echo esc_html( $title ); ?></h1>
							<p><?php echo esc_html( implode( ' · ', $facts ) ); ?></p>
						</div>
						<?php if ( $ups && current_user_can( 'update_plugins' ) ) : ?>
							<a class="button button-primary fxui-home__btn" href="<?php echo esc_url( self_admin_url( 'update-core.php' ) ); ?>"><?php echo esc_html( _n( 'Get the update', 'Get the updates', $ups, 'frebix-measurements' ) ); ?></a>
						<?php endif; ?>
					</div>
				</header>
				<div class="fxui-body fxui-home__body">
					<?php foreach ( $needs as $n ) : ?>
						<div class="fxui-need" role="status">
							<span class="fxui-need__i" aria-hidden="true">!</span>
							<p><b><?php echo esc_html( $n['title'] ); ?></b> <?php echo esc_html( $n['text'] ); ?></p>
							<?php if ( $n['action'] && $n['url'] ) : ?><a class="button" href="<?php echo esc_url( $n['url'] ); ?>"><?php echo esc_html( $n['action'] ); ?></a><?php endif; ?>
						</div>
					<?php endforeach; ?>

					<?php if ( $cards ) : ?>
						<div class="fxui-home__sh">
							<h2><?php esc_html_e( 'Your plugins', 'frebix-measurements' ); ?> <span><?php echo (int) $count; ?></span></h2>
							<?php if ( $count > 6 ) : ?>
								<label class="fxui-home__search"><span class="screen-reader-text"><?php esc_html_e( 'Search plugins', 'frebix-measurements' ); ?></span><input type="search" placeholder="<?php esc_attr_e( 'Search plugins', 'frebix-measurements' ); ?>" data-fxui-filter=".fxui-plugin"></label>
							<?php endif; ?>
						</div>
						<div class="fxui-home__grid">
							<?php foreach ( $cards as $slug => $p ) : ?>
								<?php
								if ( isset( $need_of[ $slug ] ) ) {
									$state = array( 'need', __( 'Needs you', 'frebix-measurements' ) );
								} elseif ( '' !== $p['update'] ) {
									/* translators: 1: version now, 2: new version */
									$state = array( 'upd', sprintf( __( 'Update ready · %1$s → %2$s', 'frebix-measurements' ), $p['version'], $p['update'] ) );
								} else {
									$state = array( 'ok', __( 'Up to date', 'frebix-measurements' ) );
								}
								?>
								<a class="fxui-plugin" href="<?php echo esc_url( $p['link'] ?? self::url( $slug ) ); ?>" data-fxui-name="<?php echo esc_attr( strtolower( $p['title'] . ' ' . $p['tagline'] ) ); ?>">
									<?php echo wp_kses( self::mark( $slug, 44 ), self::kses() ); ?>
									<span class="fxui-plugin__text">
										<b><?php
											echo esc_html( $p['title'] );
											?></b>
										<span class="fxui-plugin__line"><?php echo esc_html( $p['tagline'] ); ?></span>
										<span class="fxui-state fxui-state--<?php echo esc_attr( $state[0] ); ?>"><?php echo esc_html( $state[1] ); ?></span>
										<?php if ( ! empty( $p['badge']['label'] ) ) : ?><em class="fxui-plugin__badge"><?php foreach ( (array) ( $p['badge']['icons'] ?? array() ) as $bp_icon ) : ?><img src="<?php echo esc_url( $bp_icon ); ?>" alt="" width="16" height="16"><?php endforeach; ?><?php echo esc_html( $p['badge']['label'] ); ?></em><?php endif; ?>
									</span>
									<span class="fxui-plugin__go" aria-hidden="true"><?php esc_html_e( 'Open', 'frebix-measurements' ); ?></span>
								</a>
							<?php endforeach; ?>
						</div>
						<p class="fxui-home__none" hidden><?php esc_html_e( 'No plugin matches that.', 'frebix-measurements' ); ?></p>
					<?php endif; ?>

					<?php $more = $frebix && $brand['signature'] ? self::discover( $cards ) : array(); ?>
					<?php if ( $more ) : ?>
						<div class="fxui-home__sh">
							<h2><?php esc_html_e( 'More from Frebix', 'frebix-measurements' ); ?></h2>
							<a class="fxui-home__all" href="https://frebix.com/" target="_blank" rel="noopener"><?php esc_html_e( 'All plugins', 'frebix-measurements' ); ?><span class="screen-reader-text"> <?php esc_html_e( '(opens in a new tab)', 'frebix-measurements' ); ?></span></a>
						</div>
						<div class="fxui-home__more">
							<?php foreach ( $more as $m ) : ?>
								<a class="fxui-more" href="<?php echo esc_url( $m['url'] ); ?>" target="_blank" rel="noopener">
									<span class="fxui-markbox" style="width:36px;height:36px"><?php echo wp_kses( $m['mark'], self::kses() ); ?></span>
									<b><?php echo esc_html( $m['name'] ); ?></b>
									<span><?php echo esc_html( $m['line'] ); ?></span>
									<em><?php esc_html_e( 'See it', 'frebix-measurements' ); ?><span class="screen-reader-text"> <?php esc_html_e( '(opens in a new tab)', 'frebix-measurements' ); ?></span></em>
								</a>
							<?php endforeach; ?>
						</div>
					<?php endif; ?>

					<?php if ( $frebix && $brand['signature'] ) : ?>
						<footer class="fxui-home__foot">
							<a href="https://frebix.com/support/" target="_blank" rel="noopener"><?php esc_html_e( 'Help and support', 'frebix-measurements' ); ?></a>
							<a href="https://frebix.com/account/" target="_blank" rel="noopener"><?php esc_html_e( 'Your Frebix account', 'frebix-measurements' ); ?></a>
							<span class="fxui-by"><?php echo esc_html_x( 'by', 'made by', 'frebix-measurements' ); ?> <?php echo wp_kses( self::fmark( 11 ), self::kses() ); ?><b class="screen-reader-text">Frebix</b></span>
						</footer>
					<?php endif; ?>
				</div>
			</div>
			<?php
		}

		/**
		 * Up to four Frebix plugins this site doesn't have, that suit it (store plugins only with WooCommerce on).
		 * Order: plugins that go well with one the site has ('with' in the catalogue), then on shops the store plugins,
		 * then the rest in an order that changes each week, so every plugin gets its turn.
		 */
		private static function discover( array $cards ): array {
			$file = __DIR__ . '/frebix-ui-catalogue.php';
			$all  = is_readable( $file ) ? (array) include $file : array();
			$have = array();
			foreach ( $cards as $p ) {
				if ( isset( $p['file'] ) ) {
					$have[ basename( dirname( $p['file'] ) ) ] = true;
				}
			}
			$shop = class_exists( 'WooCommerce', false );
			$week = gmdate( 'o-W' );
			$out  = array();
			foreach ( $all as $m ) {
				if ( isset( $have[ $m['folder'] ] ) || ( 'store' === $m['group'] && ! $shop ) ) {
					continue;
				}
				$goes = (bool) array_intersect_key( array_flip( (array) ( $m['with'] ?? array() ) ), $have );
				$out[] = array( $m, array( $goes ? 0 : 1, ( $shop && 'store' === $m['group'] ) ? 0 : 1, crc32( $week . $m['folder'] ) ) );
			}
			usort( $out, fn( $a, $b ) => $a[1] <=> $b[1] );
			return array_slice( array_column( $out, 0 ), 0, 4 );
		}

	}
}
