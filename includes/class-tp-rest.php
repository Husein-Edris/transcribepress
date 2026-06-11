<?php
/**
 * REST API: transcription history CRUD and settings.
 *
 * All routes require the transcribepress capability plus a valid REST nonce
 * (cookie authentication). Users only ever see and delete their own items;
 * administrators may pass ?scope=all.
 *
 * @package TranscribePress
 */

defined( 'ABSPATH' ) || exit;

class TP_Rest {

	const NS = 'transcribepress/v1';

	const MAX_CONTENT_BYTES = 2097152; // 2 MB of text per transcription.
	const MAX_SEGMENTS      = 20000;
	const PER_PAGE_MAX      = 50;

	public static function register_routes() {
		register_rest_route(
			self::NS,
			'/items',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( __CLASS__, 'list_items' ),
					'permission_callback' => array( __CLASS__, 'can_use' ),
					'args'                => array(
						'page'     => array(
							'type'    => 'integer',
							'default' => 1,
							'minimum' => 1,
						),
						'per_page' => array(
							'type'    => 'integer',
							'default' => 20,
							'minimum' => 1,
							'maximum' => self::PER_PAGE_MAX,
						),
						'scope'    => array(
							'type'    => 'string',
							'enum'    => array( 'mine', 'all' ),
							'default' => 'mine',
						),
					),
				),
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( __CLASS__, 'create_item' ),
					'permission_callback' => array( __CLASS__, 'can_use' ),
				),
				array(
					'methods'             => WP_REST_Server::DELETABLE,
					'callback'            => array( __CLASS__, 'delete_all' ),
					'permission_callback' => array( __CLASS__, 'can_use' ),
				),
			)
		);

		register_rest_route(
			self::NS,
			'/items/(?P<id>\d+)',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( __CLASS__, 'get_item' ),
					'permission_callback' => array( __CLASS__, 'can_use' ),
				),
				array(
					'methods'             => WP_REST_Server::DELETABLE,
					'callback'            => array( __CLASS__, 'delete_item' ),
					'permission_callback' => array( __CLASS__, 'can_use' ),
				),
			)
		);

		register_rest_route(
			self::NS,
			'/settings',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( __CLASS__, 'get_settings' ),
					'permission_callback' => array( __CLASS__, 'can_use' ),
				),
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( __CLASS__, 'update_settings' ),
					'permission_callback' => array( __CLASS__, 'can_manage' ),
				),
			)
		);
	}

	public static function can_use() {
		return current_user_can( transcribepress_capability() );
	}

	public static function can_manage() {
		return current_user_can( 'manage_options' );
	}

	/**
	 * GET /items — paginated history, own items only unless an admin asks for all.
	 */
	public static function list_items( WP_REST_Request $request ) {
		global $wpdb;

		$table    = TP_Install::table_name();
		$page     = (int) $request['page'];
		$per_page = (int) $request['per_page'];
		$offset   = ( $page - 1 ) * $per_page;
		$all      = ( 'all' === $request['scope'] && self::can_manage() );

		if ( $all ) {
			$total = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table}" ); // phpcs:ignore WordPress.DB.PreparedSQL
			$rows  = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT * FROM {$table} ORDER BY created_at DESC, id DESC LIMIT %d OFFSET %d", // phpcs:ignore WordPress.DB.PreparedSQL
					$per_page,
					$offset
				),
				ARRAY_A
			);
		} else {
			$user_id = get_current_user_id();
			$total   = (int) $wpdb->get_var(
				$wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE user_id = %d", $user_id ) // phpcs:ignore WordPress.DB.PreparedSQL
			);
			$rows    = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT * FROM {$table} WHERE user_id = %d ORDER BY created_at DESC, id DESC LIMIT %d OFFSET %d", // phpcs:ignore WordPress.DB.PreparedSQL
					$user_id,
					$per_page,
					$offset
				),
				ARRAY_A
			);
		}

		$items = array_map( array( __CLASS__, 'format_item' ), $rows ? $rows : array() );

		return rest_ensure_response(
			array(
				'items' => $items,
				'total' => $total,
				'pages' => (int) ceil( $total / $per_page ),
			)
		);
	}

	/**
	 * GET /items/{id} — single item including segments.
	 */
	public static function get_item( WP_REST_Request $request ) {
		$row = self::find_owned_row( (int) $request['id'] );
		if ( is_wp_error( $row ) ) {
			return $row;
		}

		return rest_ensure_response( self::format_item( $row, true ) );
	}

	/**
	 * POST /items — store a finished transcription.
	 */
	public static function create_item( WP_REST_Request $request ) {
		global $wpdb;

		$params  = $request->get_json_params();
		$content = isset( $params['content'] ) && is_string( $params['content'] ) ? $params['content'] : '';
		$content = trim( wp_check_invalid_utf8( $content, true ) );

		if ( '' === $content ) {
			return new WP_Error( 'tp_empty', __( 'Transcription text is empty.', 'transcribepress' ), array( 'status' => 400 ) );
		}
		if ( strlen( $content ) > self::MAX_CONTENT_BYTES ) {
			return new WP_Error( 'tp_too_large', __( 'Transcription text exceeds the size limit.', 'transcribepress' ), array( 'status' => 413 ) );
		}

		$model = isset( $params['model'] ) ? sanitize_key( $params['model'] ) : '';
		if ( ! TP_Models::is_valid( $model ) ) {
			return new WP_Error( 'tp_bad_model', __( 'Unknown model.', 'transcribepress' ), array( 'status' => 400 ) );
		}

		$language = isset( $params['language'] ) ? substr( sanitize_key( $params['language'] ), 0, 16 ) : '';
		if ( ! TP_Models::is_valid_language( $language ) ) {
			$language = '';
		}

		$source_type = ( isset( $params['source_type'] ) && 'video' === $params['source_type'] ) ? 'video' : 'audio';

		$segments = self::sanitize_segments( isset( $params['segments'] ) ? $params['segments'] : array() );
		if ( is_wp_error( $segments ) ) {
			return $segments;
		}

		$data = array(
			'user_id'         => get_current_user_id(),
			'filename'        => sanitize_file_name( isset( $params['filename'] ) ? (string) $params['filename'] : 'untitled' ),
			'source_type'     => $source_type,
			'file_size'       => isset( $params['file_size'] ) ? max( 0, (int) $params['file_size'] ) : 0,
			'duration'        => isset( $params['duration'] ) ? max( 0, (float) $params['duration'] ) : 0,
			'language'        => $language,
			'model_used'      => $model,
			'processing_time' => isset( $params['processing_time'] ) ? max( 0, (float) $params['processing_time'] ) : 0,
			'content'         => $content,
			'segments'        => wp_json_encode( $segments ),
			'created_at'      => current_time( 'mysql' ),
		);

		$inserted = $wpdb->insert(
			TP_Install::table_name(),
			$data,
			array( '%d', '%s', '%s', '%d', '%f', '%s', '%s', '%f', '%s', '%s', '%s' )
		);

		if ( false === $inserted ) {
			return new WP_Error( 'tp_db', __( 'Could not save the transcription.', 'transcribepress' ), array( 'status' => 500 ) );
		}

		return rest_ensure_response(
			array(
				'id'      => (int) $wpdb->insert_id,
				'message' => __( 'Transcription saved.', 'transcribepress' ),
			)
		);
	}

	/**
	 * DELETE /items/{id} — delete own item (admins may delete any).
	 */
	public static function delete_item( WP_REST_Request $request ) {
		global $wpdb;

		$row = self::find_owned_row( (int) $request['id'] );
		if ( is_wp_error( $row ) ) {
			return $row;
		}

		$wpdb->delete( TP_Install::table_name(), array( 'id' => (int) $row['id'] ), array( '%d' ) );

		return rest_ensure_response( array( 'message' => __( 'Transcription deleted.', 'transcribepress' ) ) );
	}

	/**
	 * DELETE /items — clear own history (admins with scope=all clear everything).
	 */
	public static function delete_all( WP_REST_Request $request ) {
		global $wpdb;

		$table = TP_Install::table_name();

		if ( 'all' === $request->get_param( 'scope' ) && self::can_manage() ) {
			$wpdb->query( "DELETE FROM {$table}" ); // phpcs:ignore WordPress.DB.PreparedSQL
		} else {
			$wpdb->delete( $table, array( 'user_id' => get_current_user_id() ), array( '%d' ) );
		}

		return rest_ensure_response( array( 'message' => __( 'History cleared.', 'transcribepress' ) ) );
	}

	/**
	 * GET /settings
	 */
	public static function get_settings() {
		$settings = wp_parse_args( get_option( 'transcribepress_settings', array() ), TP_Install::default_settings() );
		return rest_ensure_response( $settings );
	}

	/**
	 * POST /settings — admins only.
	 */
	public static function update_settings( WP_REST_Request $request ) {
		$params   = $request->get_json_params();
		$current  = wp_parse_args( get_option( 'transcribepress_settings', array() ), TP_Install::default_settings() );
		$settings = $current;

		if ( isset( $params['default_model'] ) && TP_Models::is_valid( sanitize_key( $params['default_model'] ) ) ) {
			$settings['default_model'] = sanitize_key( $params['default_model'] );
		}
		if ( isset( $params['default_language'] ) && TP_Models::is_valid_language( (string) $params['default_language'] ) ) {
			$settings['default_language'] = (string) $params['default_language'];
		}
		if ( isset( $params['save_history'] ) ) {
			$settings['save_history'] = (bool) $params['save_history'];
		}

		update_option( 'transcribepress_settings', $settings );

		return rest_ensure_response( $settings );
	}

	/**
	 * Fetch a row and verify the current user may access it.
	 *
	 * @param int $id Item id.
	 * @return array|WP_Error
	 */
	private static function find_owned_row( $id ) {
		global $wpdb;

		$table = TP_Install::table_name();
		$row   = $wpdb->get_row(
			$wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", $id ), // phpcs:ignore WordPress.DB.PreparedSQL
			ARRAY_A
		);

		if ( ! $row ) {
			return new WP_Error( 'tp_not_found', __( 'Transcription not found.', 'transcribepress' ), array( 'status' => 404 ) );
		}

		if ( (int) $row['user_id'] !== get_current_user_id() && ! self::can_manage() ) {
			return new WP_Error( 'tp_forbidden', __( 'You may only access your own transcriptions.', 'transcribepress' ), array( 'status' => 403 ) );
		}

		return $row;
	}

	/**
	 * Validate and normalize the segments payload.
	 *
	 * @param mixed $segments Raw segments from the request.
	 * @return array|WP_Error List of { start: float, end: float, text: string }.
	 */
	private static function sanitize_segments( $segments ) {
		if ( ! is_array( $segments ) ) {
			return array();
		}
		if ( count( $segments ) > self::MAX_SEGMENTS ) {
			return new WP_Error( 'tp_too_many_segments', __( 'Too many segments.', 'transcribepress' ), array( 'status' => 413 ) );
		}

		$clean = array();
		foreach ( $segments as $segment ) {
			if ( ! is_array( $segment ) || ! isset( $segment['text'] ) ) {
				continue;
			}
			$clean[] = array(
				'start' => isset( $segment['start'] ) ? round( max( 0, (float) $segment['start'] ), 3 ) : 0,
				'end'   => isset( $segment['end'] ) ? round( max( 0, (float) $segment['end'] ), 3 ) : 0,
				'text'  => sanitize_text_field( (string) $segment['text'] ),
			);
		}

		return $clean;
	}

	/**
	 * Shape a database row for API output.
	 *
	 * @param array $row           Database row.
	 * @param bool  $with_segments Include decoded segments.
	 * @return array
	 */
	private static function format_item( $row, $with_segments = false ) {
		$item = array(
			'id'              => (int) $row['id'],
			'user_id'         => (int) $row['user_id'],
			'filename'        => $row['filename'],
			'source_type'     => $row['source_type'],
			'file_size'       => (int) $row['file_size'],
			'duration'        => (float) $row['duration'],
			'language'        => $row['language'],
			'model_used'      => $row['model_used'],
			'processing_time' => (float) $row['processing_time'],
			'content'         => $row['content'],
			'created_at'      => $row['created_at'],
		);

		if ( $with_segments ) {
			$segments         = json_decode( (string) $row['segments'], true );
			$item['segments'] = is_array( $segments ) ? $segments : array();
		}

		return $item;
	}
}
