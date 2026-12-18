<?php
/**
 * Mobile page to create and manage vouchers from a phone.
 *
 * URL: /bons-cadeaux/ (or ?bc_app=1 when pretty permalinks are off).
 * Standalone page (does not depend on the theme), reserved to logged-in users
 * with the plugin capability.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class BC_Mobile {

	const SLUG          = 'bons-cadeaux';
	const REWRITE_OPTION = 'bon_cadeau_rewrite';

	public static function init() {
		add_action( 'init', array( __CLASS__, 'rewrite' ) );
		add_filter( 'query_vars', array( __CLASS__, 'query_vars' ) );
		add_action( 'parse_request', array( __CLASS__, 'detect' ) );
		// Priority 0: run before plugins that redirect 404 pages elsewhere.
		add_action( 'template_redirect', array( __CLASS__, 'route' ), 0 );
	}

	/**
	 * Recognise /bons-cadeaux/ even when the rewrite rules were not flushed
	 * (or are overridden by another plugin / unusual permalink settings).
	 */
	public static function detect( $wp ) {
		if ( ! empty( $wp->query_vars['bc_app'] ) ) {
			return;
		}
		$path = (string) wp_parse_url( $_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		$home = (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH );
		if ( $home && 0 === strpos( $path, $home ) ) {
			$path = substr( $path, strlen( $home ) );
		}
		$path = preg_replace( '#^index\.php/#', '', trim( $path, '/' ) );
		if ( self::SLUG === $path ) {
			$wp->query_vars = array( 'bc_app' => '1' );
		} elseif ( self::SLUG . '/manifest.json' === $path ) {
			$wp->query_vars = array( 'bc_app' => 'manifest' );
		}
	}

	public static function rewrite() {
		add_rewrite_rule( '^' . self::SLUG . '/?$', 'index.php?bc_app=1', 'top' );
		add_rewrite_rule( '^' . self::SLUG . '/manifest\.json$', 'index.php?bc_app=manifest', 'top' );
		// Flush once after install / update so the pretty URL works without visiting the permalinks page.
		if ( get_option( self::REWRITE_OPTION ) !== BC_VERSION ) {
			flush_rewrite_rules( false );
			update_option( self::REWRITE_OPTION, BC_VERSION, true );
		}
	}

	public static function query_vars( $vars ) {
		$vars[] = 'bc_app';
		return $vars;
	}

	/**
	 * Public URL of the mobile page.
	 */
	public static function url( array $args = array() ) {
		$base = get_option( 'permalink_structure' )
			? home_url( '/' . self::SLUG . '/' )
			: add_query_arg( 'bc_app', 1, home_url( '/' ) );
		return $args ? add_query_arg( $args, $base ) : $base;
	}

	public static function route() {
		$app = get_query_var( 'bc_app' );
		if ( ! $app ) {
			return;
		}
		nocache_headers();

		if ( 'manifest' === $app ) {
			self::manifest();
		}
		if ( ! is_user_logged_in() ) {
			wp_safe_redirect( wp_login_url( self::url() ) );
			exit;
		}
		if ( ! current_user_can( bc_capability() ) ) {
			wp_die( esc_html__( 'Accès refusé.', 'bon-cadeau' ), 403 );
		}

		if ( 'POST' === $_SERVER['REQUEST_METHOD'] ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
			self::handle_post();
		}

		// phpcs:disable WordPress.Security.NonceVerification
		$view = isset( $_GET['vue'] ) ? sanitize_key( $_GET['vue'] ) : 'creer';
		$id   = absint( $_GET['id'] ?? 0 );
		// phpcs:enable

		self::header();
		if ( 'bon' === $view && BC_Vouchers::POST_TYPE === get_post_type( $id ) ) {
			self::view_voucher( $id );
		} elseif ( 'lot' === $view && BC_Vouchers::POST_TYPE === get_post_type( $id ) ) {
			self::view_lot( $id );
		} elseif ( 'liste' === $view ) {
			self::view_list();
		} else {
			self::view_create();
		}
		self::footer( $view );
		exit;
	}

	/* ------------------------------------------------------------------ */
	/* Actions                                                             */
	/* ------------------------------------------------------------------ */

	private static function handle_post() {
		$do = sanitize_key( $_POST['bc_do'] ?? '' ); // phpcs:ignore WordPress.Security.NonceVerification
		check_admin_referer( 'bc_mobile_' . $do );

		if ( 'creer' === $do ) {
			$input = isset( $_POST['bc'] ) && is_array( $_POST['bc'] ) ? wp_unslash( $_POST['bc'] ) : array(); // phpcs:ignore -- sanitized in create().
			$email = sanitize_email( wp_unslash( $_POST['bc_email'] ?? '' ) );
			$qty   = absint( $_POST['bc_qty'] ?? 1 );
			$ids   = BC_Vouchers::create_many( array_map( 'strval', array_filter( $input, 'is_scalar' ) ), $qty );
			if ( is_wp_error( $ids ) ) {
				set_transient( 'bc_m_error_' . get_current_user_id(), $ids->get_error_message(), 60 );
				set_transient( 'bc_m_old_' . get_current_user_id(), array_merge( $input, array( 'bc_email' => $email, 'bc_qty' => $qty ) ), 300 );
				wp_safe_redirect( self::url() );
				exit;
			}
			$id  = $ids[0];
			$msg = count( $ids ) > 1 ? 'lot' : 'cree';
			if ( $email ) {
				$msg = BC_Vouchers::send_email( $id, $email, true ) ? 'envoye' : 'echec';
			}
			wp_safe_redirect( self::url( array( 'vue' => count( $ids ) > 1 ? 'lot' : 'bon', 'id' => $id, 'msg' => $msg ) ) );
			exit;
		}

		$id = absint( $_POST['id'] ?? 0 ); // phpcs:ignore WordPress.Security.NonceVerification
		if ( BC_Vouchers::POST_TYPE !== get_post_type( $id ) ) {
			wp_die( esc_html__( 'Bon introuvable.', 'bon-cadeau' ), 404 );
		}
		if ( 'email' === $do ) {
			$lot = ! empty( $_POST['lot'] );
			$ok  = BC_Vouchers::send_email( $id, sanitize_email( wp_unslash( $_POST['email'] ?? '' ) ), $lot );
			wp_safe_redirect( self::url( array( 'vue' => $lot ? 'lot' : 'bon', 'id' => $id, 'msg' => $ok ? 'envoye' : 'echec' ) ) );
			exit;
		}
		if ( 'statut' === $do ) {
			BC_Vouchers::set_status( $id, sanitize_key( $_POST['statut'] ?? '' ) );
			wp_safe_redirect( self::url( array( 'vue' => 'bon', 'id' => $id, 'msg' => 'statut' ) ) );
			exit;
		}
		wp_die( esc_html__( 'Action inconnue.', 'bon-cadeau' ), 400 );
	}

	private static function hidden( $do, $id = 0 ) {
		wp_nonce_field( 'bc_mobile_' . $do );
		echo '<input type="hidden" name="bc_do" value="' . esc_attr( $do ) . '" />';
		if ( $id ) {
			echo '<input type="hidden" name="id" value="' . esc_attr( $id ) . '" />';
		}
	}

	private static function message() {
		$messages = array(
			'cree'   => array( 'ok', __( 'Bon cadeau créé.', 'bon-cadeau' ) ),
			'lot'    => array( 'ok', __( 'Bons cadeaux créés.', 'bon-cadeau' ) ),
			'envoye' => array( 'ok', __( 'Envoyé par e-mail.', 'bon-cadeau' ) ),
			'echec'  => array( 'err', __( "L'e-mail n'a pas pu être envoyé.", 'bon-cadeau' ) ),
			'statut' => array( 'ok', __( 'Statut mis à jour.', 'bon-cadeau' ) ),
		);
		$key = sanitize_key( $_GET['msg'] ?? '' ); // phpcs:ignore WordPress.Security.NonceVerification
		if ( isset( $messages[ $key ] ) ) {
			printf( '<div class="msg %s">%s</div>', esc_attr( $messages[ $key ][0] ), esc_html( $messages[ $key ][1] ) );
		}
		$error = get_transient( 'bc_m_error_' . get_current_user_id() );
		if ( $error ) {
			delete_transient( 'bc_m_error_' . get_current_user_id() );
			printf( '<div class="msg err">%s</div>', esc_html( $error ) );
		}
	}

	/* ------------------------------------------------------------------ */
	/* Views                                                               */
	/* ------------------------------------------------------------------ */

	private static function view_create() {
		$t      = BC_Template::get();
		$fields = BC_Fields::all();
		$used   = array_intersect( BC_Fields::used_in_zones( $t['zones'] ), array_keys( $fields ) );
		$manual = array_filter( $used, function ( $k ) use ( $fields ) { return 'manual' === $fields[ $k ]['type']; } );
		$auto   = array_keys( array_filter( $fields, function ( $f ) { return 'auto' === $f['type']; } ) );
		$old    = get_transient( 'bc_m_old_' . get_current_user_id() );
		$old    = is_array( $old ) ? $old : array();
		delete_transient( 'bc_m_old_' . get_current_user_id() );

		self::message();
		if ( ! BC_Template::image_path( $t ) ) {
			echo '<div class="msg err">' . esc_html__( "Aucun visuel n'est configuré : réglez d'abord le modèle depuis l'administration (Bons cadeaux → Modèle du bon).", 'bon-cadeau' ) . '</div>';
		}
		?>
		<form method="post" class="card" id="bc-create">
			<?php self::hidden( 'creer' ); ?>
			<h1><?php esc_html_e( 'Nouveau bon cadeau', 'bon-cadeau' ); ?></h1>

			<?php foreach ( $manual as $key ) : ?>
				<?php self::input( $key, $fields[ $key ], $old[ $key ] ?? '', 'valeur' === $key ); ?>
			<?php endforeach; ?>

			<div class="field">
				<span><?php esc_html_e( 'Nombre de bons', 'bon-cadeau' ); ?></span>
				<div class="qty">
					<button type="button" class="btn" data-step="-1" aria-label="<?php esc_attr_e( 'Moins', 'bon-cadeau' ); ?>">−</button>
					<input type="number" name="bc_qty" id="bc-qty" min="1" max="<?php echo esc_attr( BC_Vouchers::MAX_QTY ); ?>" inputmode="numeric" value="<?php echo esc_attr( $old['bc_qty'] ?? 1 ); ?>" />
					<button type="button" class="btn" data-step="1" aria-label="<?php esc_attr_e( 'Plus', 'bon-cadeau' ); ?>">+</button>
				</div>
				<p class="hint"><?php esc_html_e( 'Ex. : 2 bons biplace → 2 bons identiques, chacun avec son code, dans un seul PDF.', 'bon-cadeau' ); ?></p>
			</div>

			<label class="field">
				<span><?php esc_html_e( 'Envoyer par e-mail à (optionnel)', 'bon-cadeau' ); ?></span>
				<input type="email" name="bc_email" inputmode="email" autocomplete="email" value="<?php echo esc_attr( $old['bc_email'] ?? '' ); ?>" placeholder="email@exemple.fr" />
			</label>

			<details>
				<summary><?php esc_html_e( 'Options (code, numéro, dates)', 'bon-cadeau' ); ?></summary>
				<p class="hint"><?php esc_html_e( 'Laissez vide : rempli automatiquement.', 'bon-cadeau' ); ?></p>
				<?php foreach ( $auto as $key ) : ?>
					<?php self::input( $key, $fields[ $key ], $old[ $key ] ?? '', false, true ); ?>
				<?php endforeach; ?>
			</details>

			<button type="submit" class="btn primary big" id="bc-submit" data-one="<?php esc_attr_e( 'Générer le bon', 'bon-cadeau' ); ?>" data-many="<?php esc_attr_e( 'Générer les %d bons', 'bon-cadeau' ); ?>"><?php esc_html_e( 'Générer le bon', 'bon-cadeau' ); ?></button>
		</form>
		<?php
	}

	private static function input( $key, array $field, $value, $autofocus = false, $auto = false ) {
		?>
		<label class="field">
			<span><?php echo esc_html( $field['label'] ); ?></span>
			<?php if ( 'textarea' === $field['input'] ) : ?>
				<textarea name="bc[<?php echo esc_attr( $key ); ?>]" rows="3"><?php echo esc_textarea( $value ); ?></textarea>
			<?php else : ?>
				<input
					type="<?php echo esc_attr( $field['input'] ); ?>"
					name="bc[<?php echo esc_attr( $key ); ?>]"
					value="<?php echo esc_attr( $value ); ?>"
					<?php if ( $auto ) : ?>
						placeholder="<?php esc_attr_e( 'Automatique', 'bon-cadeau' ); ?>"
					<?php elseif ( ! empty( $field['placeholder'] ) ) : ?>
						placeholder="<?php echo esc_attr( $field['placeholder'] ); ?>"
					<?php endif; ?>
					<?php echo $autofocus ? 'autofocus' : ''; ?> />
			<?php endif; ?>
		</label>
		<?php
	}

	private static function view_voucher( $id ) {
		$raw     = (array) get_post_meta( $id, '_bc_values', true );
		$values  = BC_Vouchers::display_values( $raw );
		$status  = get_post_meta( $id, '_bc_status', true );
		$email   = get_post_meta( $id, '_bc_email', true );
		$expired = ! empty( $raw['date_expiration'] ) && $raw['date_expiration'] < current_time( 'Y-m-d' );
		$png     = BC_Admin::action_url( 'bc_download', $id, array( 'format' => 'png', 'inline' => 1 ) );
		$pdf     = BC_Admin::action_url( 'bc_download', $id, array( 'format' => 'pdf' ) );
		$print   = BC_Admin::action_url( 'bc_download', $id, array( 'format' => 'print' ) );
		$name    = 'bon-cadeau-' . sanitize_file_name( $values['code'] ?? $id ) . '.pdf';

		$lot_ids = BC_Vouchers::batch_ids( $id );

		self::message();
		if ( count( $lot_ids ) > 1 ) {
			printf(
				'<a class="lot-link" href="%s">%s</a>',
				esc_url( self::url( array( 'vue' => 'lot', 'id' => $lot_ids[0] ) ) ),
				esc_html( sprintf( /* translators: %d: number of vouchers */ __( '← Voir tout le lot (%d bons)', 'bon-cadeau' ), count( $lot_ids ) ) )
			);
		}
		?>
		<div class="card">
			<img class="voucher" src="<?php echo esc_url( $png ); ?>" alt="" />
			<p class="meta">
				<strong><?php echo esc_html( $values['code'] ?? '' ); ?></strong>
				<?php if ( 'used' === $status ) : ?>
					<span class="badge used"><?php esc_html_e( 'Utilisé', 'bon-cadeau' ); ?></span>
				<?php elseif ( $expired ) : ?>
					<span class="badge expired"><?php esc_html_e( 'Expiré', 'bon-cadeau' ); ?></span>
				<?php else : ?>
					<span class="badge valid"><?php esc_html_e( 'Valide', 'bon-cadeau' ); ?></span>
				<?php endif; ?>
			</p>

			<div class="actions">
				<button type="button" class="btn primary" id="bc-share" data-pdf="<?php echo esc_url( $pdf ); ?>" data-name="<?php echo esc_attr( $name ); ?>" hidden><?php esc_html_e( 'Partager (WhatsApp, SMS…)', 'bon-cadeau' ); ?></button>
				<a class="btn" href="<?php echo esc_url( $pdf ); ?>"><?php esc_html_e( 'Télécharger le PDF', 'bon-cadeau' ); ?></a>
				<a class="btn" href="<?php echo esc_url( $print ); ?>" target="_blank"><?php esc_html_e( 'Imprimer', 'bon-cadeau' ); ?></a>
				<a class="btn" href="<?php echo esc_url( BC_Admin::overlay_url( $id ) ); ?>" target="_blank"><?php esc_html_e( 'Imprimer sur mon bon pré-imprimé', 'bon-cadeau' ); ?></a>
			</div>

			<form method="post" class="inline">
				<?php self::hidden( 'email', $id ); ?>
				<input type="email" name="email" inputmode="email" required value="<?php echo esc_attr( $email ); ?>" placeholder="email@exemple.fr" />
				<button type="submit" class="btn"><?php esc_html_e( 'Envoyer par e-mail', 'bon-cadeau' ); ?></button>
			</form>

			<form method="post">
				<?php self::hidden( 'statut', $id ); ?>
				<?php if ( 'used' === $status ) : ?>
					<input type="hidden" name="statut" value="valid" />
					<button type="submit" class="btn ghost"><?php esc_html_e( 'Remettre valide', 'bon-cadeau' ); ?></button>
				<?php else : ?>
					<input type="hidden" name="statut" value="used" />
					<button type="submit" class="btn ghost"><?php esc_html_e( 'Marquer comme utilisé', 'bon-cadeau' ); ?></button>
				<?php endif; ?>
			</form>
		</div>
		<a class="btn primary big" href="<?php echo esc_url( self::url() ); ?>"><?php esc_html_e( 'Créer un autre bon', 'bon-cadeau' ); ?></a>
		<?php
	}

	/**
	 * Several vouchers created together: shared PDF / print / email.
	 */
	private static function view_lot( $id ) {
		$ids   = BC_Vouchers::batch_ids( $id );
		$first = $ids[0];
		$pdf   = BC_Admin::action_url( 'bc_download', $first, array( 'format' => 'pdf', 'lot' => 1 ) );
		$print = BC_Admin::action_url( 'bc_download', $first, array( 'format' => 'print', 'lot' => 1 ) );
		$name  = 'bons-cadeaux-' . sanitize_file_name( get_post_meta( $first, '_bc_code', true ) ) . '.pdf';

		self::message();
		?>
		<div class="card">
			<h1><?php echo esc_html( sprintf( /* translators: %d: number of vouchers */ _n( '%d bon cadeau', '%d bons cadeaux', count( $ids ), 'bon-cadeau' ), count( $ids ) ) ); ?></h1>

			<div class="actions">
				<button type="button" class="btn primary" id="bc-share" data-pdf="<?php echo esc_url( $pdf ); ?>" data-name="<?php echo esc_attr( $name ); ?>" hidden><?php esc_html_e( 'Partager tous les bons (WhatsApp, SMS…)', 'bon-cadeau' ); ?></button>
				<a class="btn" href="<?php echo esc_url( $pdf ); ?>"><?php esc_html_e( 'Télécharger le PDF (tous les bons)', 'bon-cadeau' ); ?></a>
				<a class="btn" href="<?php echo esc_url( $print ); ?>" target="_blank"><?php esc_html_e( 'Imprimer tous les bons', 'bon-cadeau' ); ?></a>
				<a class="btn" href="<?php echo esc_url( BC_Admin::overlay_url( $first, true ) ); ?>" target="_blank"><?php esc_html_e( 'Imprimer sur mes bons pré-imprimés', 'bon-cadeau' ); ?></a>
			</div>

			<form method="post" class="inline">
				<?php self::hidden( 'email', $first ); ?>
				<input type="hidden" name="lot" value="1" />
				<input type="email" name="email" inputmode="email" required value="<?php echo esc_attr( get_post_meta( $first, '_bc_email', true ) ); ?>" placeholder="email@exemple.fr" />
				<button type="submit" class="btn"><?php esc_html_e( 'Envoyer tout', 'bon-cadeau' ); ?></button>
			</form>
		</div>

		<?php
		foreach ( $ids as $one ) :
			$raw     = (array) get_post_meta( $one, '_bc_values', true );
			$status  = get_post_meta( $one, '_bc_status', true );
			$expired = ! empty( $raw['date_expiration'] ) && $raw['date_expiration'] < current_time( 'Y-m-d' );
			?>
			<a class="card lot-item" href="<?php echo esc_url( self::url( array( 'vue' => 'bon', 'id' => $one ) ) ); ?>">
				<img class="voucher" src="<?php echo esc_url( BC_Admin::action_url( 'bc_download', $one, array( 'format' => 'png', 'inline' => 1 ) ) ); ?>" alt="" />
				<span class="meta">
					<strong><?php echo esc_html( $raw['code'] ?? '' ); ?></strong>
					<?php if ( 'used' === $status ) : ?>
						<span class="badge used"><?php esc_html_e( 'Utilisé', 'bon-cadeau' ); ?></span>
					<?php elseif ( $expired ) : ?>
						<span class="badge expired"><?php esc_html_e( 'Expiré', 'bon-cadeau' ); ?></span>
					<?php else : ?>
						<span class="badge valid"><?php esc_html_e( 'Valide', 'bon-cadeau' ); ?></span>
					<?php endif; ?>
				</span>
			</a>
		<?php endforeach; ?>

		<a class="btn primary big" href="<?php echo esc_url( self::url() ); ?>"><?php esc_html_e( 'Créer un autre bon', 'bon-cadeau' ); ?></a>
		<?php
	}

	private static function view_list() {
		$search = sanitize_text_field( wp_unslash( $_GET['s'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification
		$args   = array(
			'post_type'      => BC_Vouchers::POST_TYPE,
			'post_status'    => 'publish',
			'posts_per_page' => 30,
			'orderby'        => 'date',
			'order'          => 'DESC',
		);
		if ( $search ) {
			$args['s'] = $search;
		}
		$posts = get_posts( $args );
		?>
		<form method="get" action="<?php echo esc_url( self::url() ); ?>" class="search">
			<?php if ( ! get_option( 'permalink_structure' ) ) : ?>
				<input type="hidden" name="bc_app" value="1" />
			<?php endif; ?>
			<input type="hidden" name="vue" value="liste" />
			<input type="search" name="s" value="<?php echo esc_attr( $search ); ?>" placeholder="<?php esc_attr_e( 'Rechercher un code', 'bon-cadeau' ); ?>" autocapitalize="characters" />
			<button type="submit" class="btn"><?php esc_html_e( 'OK', 'bon-cadeau' ); ?></button>
		</form>
		<?php if ( ! $posts ) : ?>
			<p class="empty"><?php esc_html_e( 'Aucun bon trouvé.', 'bon-cadeau' ); ?></p>
		<?php endif; ?>
		<ul class="list">
			<?php
			foreach ( $posts as $post ) :
				$raw     = (array) get_post_meta( $post->ID, '_bc_values', true );
				$v       = BC_Vouchers::display_values( $raw );
				$status  = get_post_meta( $post->ID, '_bc_status', true );
				$expired = ! empty( $raw['date_expiration'] ) && $raw['date_expiration'] < current_time( 'Y-m-d' );
				$badge   = 'used' === $status ? array( 'used', __( 'Utilisé', 'bon-cadeau' ) ) : ( $expired ? array( 'expired', __( 'Expiré', 'bon-cadeau' ) ) : array( 'valid', __( 'Valide', 'bon-cadeau' ) ) );
				?>
				<li>
					<a href="<?php echo esc_url( self::url( array( 'vue' => 'bon', 'id' => $post->ID ) ) ); ?>">
						<span class="l1"><strong><?php echo esc_html( $v['code'] ?? $post->post_title ); ?></strong> <span class="badge <?php echo esc_attr( $badge[0] ); ?>"><?php echo esc_html( $badge[1] ); ?></span></span>
						<span class="l2"><?php
						$amount = $v['valeur'] ?? '';
						if ( BC_Fields::is_amount( $amount ) ) {
							$amount = BC_Fields::money( $amount );
						}
						echo esc_html( trim( $amount . ' · ' . ( $v['beneficiaire'] ?? '' ), ' ·' ) );
						?></span>
						<span class="l3"><?php echo esc_html( $v['date_emission'] ?? '' ); ?></span>
					</a>
				</li>
			<?php endforeach; ?>
		</ul>
		<?php
	}

	/* ------------------------------------------------------------------ */
	/* Layout                                                              */
	/* ------------------------------------------------------------------ */

	private static function manifest() {
		header( 'Content-Type: application/manifest+json; charset=utf-8' );
		echo wp_json_encode(
			array(
				'name'             => __( 'Bons cadeaux', 'bon-cadeau' ) . ' – ' . get_bloginfo( 'name' ),
				'short_name'       => __( 'Bons cadeaux', 'bon-cadeau' ),
				'start_url'        => self::url(),
				'display'          => 'standalone',
				'background_color' => '#ffffff',
				'theme_color'      => '#2271b1',
				'icons'            => get_site_icon_url( 512 ) ? array(
					array(
						'src'   => get_site_icon_url( 512 ),
						'sizes' => '512x512',
					),
				) : array(),
			)
		);
		exit;
	}

	private static function header() {
		$manifest = get_option( 'permalink_structure' ) ? home_url( '/' . self::SLUG . '/manifest.json' ) : add_query_arg( 'bc_app', 'manifest', home_url( '/' ) );
		?>
<!doctype html>
<html <?php language_attributes(); ?>>
<head>
<meta charset="<?php bloginfo( 'charset' ); ?>" />
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover" />
<meta name="robots" content="noindex, nofollow" />
<meta name="theme-color" content="#2271b1" />
<meta name="apple-mobile-web-app-capable" content="yes" />
<meta name="mobile-web-app-capable" content="yes" />
<meta name="apple-mobile-web-app-title" content="<?php esc_attr_e( 'Bons cadeaux', 'bon-cadeau' ); ?>" />
<link rel="manifest" href="<?php echo esc_url( $manifest ); ?>" />
<?php if ( get_site_icon_url( 180 ) ) : ?>
<link rel="apple-touch-icon" href="<?php echo esc_url( get_site_icon_url( 180 ) ); ?>" />
<?php endif; ?>
<title><?php esc_html_e( 'Bons cadeaux', 'bon-cadeau' ); ?></title>
<link rel="stylesheet" href="<?php echo esc_url( BC_URL . 'assets/mobile.css?ver=' . BC_VERSION ); ?>" />
</head>
<body>
<header class="top">
	<span class="brand"><?php echo esc_html( get_bloginfo( 'name' ) ); ?></span>
</header>
<main>
		<?php
	}

	private static function footer( $view ) {
		$tabs = array(
			'creer' => array( self::url(), __( 'Créer', 'bon-cadeau' ) ),
			'liste' => array( self::url( array( 'vue' => 'liste' ) ), __( 'Mes bons', 'bon-cadeau' ) ),
		);
		?>
</main>
<nav class="tabs">
		<?php foreach ( $tabs as $key => $tab ) : ?>
	<a href="<?php echo esc_url( $tab[0] ); ?>" class="<?php echo ( $key === $view || ( in_array( $view, array( 'bon', 'lot' ), true ) && 'liste' === $key ) ) ? 'current' : ''; ?>"><?php echo esc_html( $tab[1] ); ?></a>
		<?php endforeach; ?>
</nav>
<script>
(function () {
	var btn = document.getElementById('bc-share');
	if (btn && navigator.canShare && window.File) {
		var probe = new File([''], 'x.pdf', { type: 'application/pdf' });
		if (navigator.canShare({ files: [probe] })) {
			// Preload the PDF so navigator.share() runs right inside the tap (required by iOS).
			var file = null;
			fetch(btn.dataset.pdf, { credentials: 'same-origin' })
				.then(function (r) { return r.blob(); })
				.then(function (blob) {
					file = new File([blob], btn.dataset.name, { type: 'application/pdf' });
					btn.hidden = false;
				})
				.catch(function () {});
			btn.addEventListener('click', function () {
				if (file) {
					navigator.share({ files: [file], title: <?php echo wp_json_encode( __( 'Bon cadeau', 'bon-cadeau' ) ); ?> }).catch(function () {});
				}
			});
		}
	}
	// Quantity − / + buttons.
	var qty = document.getElementById('bc-qty');
	if (qty) {
		document.querySelectorAll('.qty [data-step]').forEach(function (b) {
			b.addEventListener('click', function () {
				var v = (parseInt(qty.value, 10) || 1) + parseInt(b.dataset.step, 10);
				qty.value = Math.max(1, Math.min(parseInt(qty.max, 10), v));
				label();
			});
		});
		var submit = document.getElementById('bc-submit');
		var label = function () {
			var n = parseInt(qty.value, 10) || 1;
			submit.textContent = n > 1 ? submit.dataset.many.replace('%d', n) : submit.dataset.one;
		};
		qty.addEventListener('input', label);
		label();
	}
	// Prevent double submit.
	document.querySelectorAll('form').forEach(function (f) {
		f.addEventListener('submit', function () {
			var b = f.querySelector('button[type=submit]');
			if (b) { setTimeout(function () { b.disabled = true; }, 0); }
		});
	});
})();
</script>
</body>
</html>
		<?php
	}
}
