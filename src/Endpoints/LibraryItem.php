<?php

namespace CAC\GroupLibrary\Endpoints;

use \WP_REST_Controller;
use \WP_REST_Server;
use \WP_REST_Request;
use \WP_REST_Response;

use \CAC\GroupLibrary\LibraryItem\Item;
use \CAC\GroupLibrary\LibraryItem\Query;
use \CAC\GroupLibrary\Folder;
use \CAC\GroupLibrary\Sync\BuddyPressGroupDocumentsSync;
use \CAC\GroupLibrary\Sync\BuddyPressDocsSync;

use \BP_Group_Documents;
use \BP_Docs_Query;

/**
 * library-item endpoint.
 */
class LibraryItem extends WP_REST_Controller {
	/**
	 * Register endpoint routes.
	 */
	public function register_routes() {
		$version = '1';
		$namespace = 'cacgl/v' . $version;

		register_rest_route( $namespace, '/library-items', array(
			array(
				'methods'         => WP_REST_Server::CREATABLE,
				'callback'        => array( $this, 'create_item' ),
				'permission_callback' => array( $this, 'create_item_permissions_check' ),
				'args'            => $this->get_endpoint_args_for_item_schema( true ),
			),
		) );

		register_rest_route( $namespace, '/library-items/(?P<item_id>[\d]+)', array(
			array(
				'methods'         => WP_REST_Server::EDITABLE,
				'callback'        => array( $this, 'edit_item' ),
				'permission_callback' => array( $this, 'edit_item_permissions_check' ),
				'args'            => $this->get_endpoint_args_for_item_schema( true ),
			),
		) );

		register_rest_route( $namespace, '/library-items/(?P<item_id>[\d]+)', array(
			array(
				'methods'         => WP_REST_Server::DELETABLE,
				'callback'        => array( $this, 'delete_item' ),
				'permission_callback' => array( $this, 'delete_item_permissions_check' ),
				'args'            => $this->get_endpoint_args_for_item_schema( true ),
			),
		) );

		register_rest_route( $namespace, '/library-items', array(
			array(
				'methods'         => WP_REST_Server::READABLE,
				'callback'        => array( $this, 'get_items' ),
				'permission_callback' => array( $this, 'get_items_permissions_check' ),
				'args'            => $this->get_endpoint_args_for_item_schema( true ),
			),
		) );
	}

	/**
	 * Permission check for creating item.
	 *
	 * @param WP_REST_Request $request
	 * @return bool
	 */
	public function create_item_permissions_check( $request ) {
		if ( ! is_user_logged_in() ) {
			return false;
		}

		$group_id = $request->get_param( 'groupId' );

		if ( ! $group_id || ! groups_is_user_member( get_current_user_id(), $group_id ) ) {
			return false;
		}

		return true;
	}

	/**
	 * Creates a library item.
	 *
	 * @param WP_REST_Request $request
	 * @return WP_REST_Response
	 */
	public function create_item( $request ) {
		$params = $request->get_params();

		$retval = [
			'success' => false,
			'message' => '',
		];

		$item_type = isset( $params['itemType'] ) ? $params['itemType'] : '';
		if ( ! $item_type ) {
			return rest_ensure_response( $retval );
		}

		if ( ! empty( $params['silentUpdate'] ) ) {
			$this->silence_update();
		}

		switch ( $item_type ) {
			case 'externalLink' :
				$retval = $this->save_external_link( $params );
			break;

			case 'bpGroupDocument' :
				$file_params = $request->get_file_params();
				$retval = $this->save_bp_group_document( $params, $file_params['file'] );
			break;

			case 'bpDoc' :
				$retval = $this->save_bp_doc( $params );
			break;
		}

		return rest_ensure_response( $retval );
	}

	/**
	 * Permission check for editing item.
	 *
	 * @param WP_REST_Request $request
	 * @return bool
	 */
	public function edit_item_permissions_check( $request ) {
		$item_id = $request->get_param( 'item_id' );
		$item    = new Item( $item_id );

		if ( ! $item->exists() ) {
			return false;
		}

		return $item->get_can_edit( get_current_user_id() );
	}

	/**
	 * Edits a library item.
	 *
	 * @param WP_REST_Request $request
	 * @return WP_REST_Response
	 */
	public function edit_item( $request ) {
		$params  = $request->get_params();
		$item_id = $request->get_param( 'item_id' );

		if ( ! empty( $params['silentUpdate'] ) ) {
			$this->silence_update();
		}

		$retval = [
			'success' => false,
			'message' => '',
		];

		$item = new Item( $item_id );
		if ( ! $item->exists() ) {
			return $retval;
		}

		switch ( $item->get_item_type() ) {
			case 'external_link' :
				$retval = $this->save_external_link( $params );
			break;

			case 'bp_doc' :
				$file_params = $request->get_file_params();
				$retval = $this->save_bp_doc( $params );
			break;

			case 'bp_group_document' :
				$file_params = $request->get_file_params();
				$file_param  = $file_params ? $file_params['file'] : [];
				$retval = $this->save_bp_group_document( $params, $file_param );
			break;
		}

		return rest_ensure_response( $retval );
	}

	/**
	 * Permission check for deleting item.
	 *
	 * @param WP_REST_Request $request
	 * @return bool
	 */
	public function delete_item_permissions_check( $request ) {
		$item_id = $request->get_param( 'item_id' );
		$item    = new Item( $item_id );

		if ( ! $item->exists() ) {
			return false;
		}

		return $item->get_can_edit( get_current_user_id() );
	}

	/**
	 * Deletes a library item.
	 *
	 * @param WP_REST_Request $request
	 * @return WP_REST_Response
	 */
	public function delete_item( $request ) {
		$item_id = $request->get_param( 'item_id' );

		$retval = [
			'success' => false,
			'message' => '',
		];

		$item = new Item( $item_id );
		if ( ! $item->exists() ) {
			return $retval;
		}

		switch ( $item->get_item_type() ) {
			case 'external_link':
				$retval = $this->delete_external_link( $item_id );
				break;

			case 'bp_group_document':
				$retval = $this->delete_bp_group_document( $item_id );
				break;

			case 'bp_doc':
				$retval = $this->delete_bp_doc( $item_id );
				break;
		}

		return rest_ensure_response( $retval );
	}

	protected function save_external_link( $params ) {
		$retval = [
			'success' => false,
			'message' => '',
		];

		$group_id = $params['groupId'];

		if ( empty( $params['title'] ) || empty( $params['url'] ) ) {
			$retval['message'] = 'You must provide a title and a link.';
			return $retval;
		}

		$item_id = ! empty( $params['item_id'] ) ? (int) $params['item_id'] : null;

		$library_item = new Item( $item_id );
		$library_item->set_date_modified( date( 'Y-m-d H:i:s' ) );
		$library_item->set_group_id( $group_id );
		$library_item->set_item_type( 'external_link' );
		$library_item->set_user_id( get_current_user_id() );
		$library_item->set_title( $params['title'] );
		$library_item->set_url( $params['url'] );

		if ( ! empty( $params['description'] ) ) {
			$library_item->set_description( $params['description'] );
		}

		if ( ! empty( $params['folder'] ) ) {
			// Handle folder as an array (new behavior) or convert single value to array
			$folders = is_array( $params['folder'] ) ? $params['folder'] : [ $params['folder'] ];
			
			// Filter out '_addNew' if present and add newFolderTitle if provided
			$folders = array_filter( $folders, function( $folder ) {
				return '_addNew' !== $folder;
			} );
			
			if ( ! empty( $params['newFolderTitle'] ) ) {
				$folders[] = $params['newFolderTitle'];
			}
			
			$library_item->set_folders( $folders );
		} else {
			$library_item->set_folders( [] );
		}

		$saved = $library_item->save();

		self::create_activity_item( $library_item );

		if ( $saved ) {
			$retval['success'] = true;
			$retval['message'] = $item_id ? 'Your external link was updated successfully.' : 'Your external link was added successfully';
		}

		return rest_ensure_response( $retval );
	}

	protected function delete_external_link( $item_id ) {
		$item = new Item( $item_id );

		$retval = [
			'success' => false,
			'message' => '',
		];

		if ( $item->delete() ) {
			$retval['success'] = true;
			$retval['message'] = 'Your external link was deleted successfully.';
		}

		return $retval;
	}

	/**
	 * Sets the 'file' column for an existing BP Group Documents document.
	 *
	 * @param int    $doc_id   Document ID.
	 * @param string $basename File basename.
	 * @return int|false Number of rows updated, or false on error.
	 */
	protected function set_bp_group_document_file( $doc_id, $basename ) {
		global $wpdb;

		return $wpdb->update(
			buddypress()->group_documents->table_name,
			[ 'file' => $basename ],
			[ 'id' => (int) $doc_id ],
			[ '%s' ],
			[ '%d' ]
		);
	}

	protected function save_bp_group_document( $params, $file_params ) {
		$retval = [
			'success' => false,
		];

		$error_message = '';
		if ( ! empty( $file_params['error'] ) ) {
			switch( $file_params['error'] ) {
				case UPLOAD_ERR_INI_SIZE:
					$error_message = 'There was a problem; your file is larger than is allowed by the site administrator.';
				break;
				case UPLOAD_ERR_PARTIAL:
					$error_message = 'There was a problem; the file was only partially uploaded.';
				break;
				case UPLOAD_ERR_NO_FILE:
					$error_message = 'There was a problem; no file was found for the upload.';
				break;
				case UPLOAD_ERR_NO_TMP_DIR:
					$error_message = 'There was a problem; the temporary folder for the file is missing.';
				break;
				case UPLOAD_ERR_CANT_WRITE:
					$error_message = 'There was a problem; the file could not be saved.';
				break;
			}
		}

		if ( $error_message ) {
			$retval['message'] = $error_message;
			return $retval;
		}

		// If the user didn't specify a display name, use the file name (before the timestamp).
		if ( empty( $params['title'] ) ) {
			$params['title'] = basename( $file_params['name'] );
		}

		$doc_id  = null;
		$item_id = ! empty( $params['itemId'] ) ? (int) $params['itemId'] : null;
		if ( $item_id ) {
			$item   = new Item( $item_id );
			$doc_id = $item->get_source_item_id();
		}

		$doc = new BP_Group_Documents( $doc_id );

		// When editing, a file is optional. If one is provided, it replaces the existing file.
		$is_new_file   = ! $item_id || ! empty( $file_params['tmp_name'] );
		$is_replace    = $item_id && $is_new_file;
		$old_file      = $is_replace ? $doc->file : '';
		$old_file_path = $old_file ? $doc->get_path( 1 ) : null;

		$doc->user_id     = get_current_user_id();
		$doc->group_id    = $params['groupId'];
		$doc->name        = $params['title'];
		$doc->description = $params['description'];
		$doc->featured    = false;

		$file_path = null;
		if ( $is_new_file ) {
			$basename = $this->validate_bp_group_document_upload( $file_params );
			if ( is_wp_error( $basename ) ) {
				$retval['message'] = $basename->get_error_message();
				return $retval;
			}

			$doc->file = $basename;

			// Ensure uniqueness.
			$file_path = $doc->get_path( 0, 1 );
			$counter   = 2;
			$pathparts = pathinfo( $file_path );
			while ( file_exists( $file_path ) ) {
				$basename  = $pathparts['filename'] . '-' . $counter . '.' . $pathparts['extension'];

				$doc->file = $basename;
				$file_path = $doc->get_path( 0, 0 );

				$counter++;
			}

			if ( ! move_uploaded_file( $file_params['tmp_name'], $file_path ) ) {
				$retval['message'] = 'There was a problem saving your file, please try again.';
				return $retval;
			}
		}

		/*
		 * BP_Group_Documents::save() only writes the 'file' column on insert, so
		 * on replacement we update it ourselves. This must happen before save(),
		 * because save() triggers the library sync, which reads from the DB.
		 */
		if ( $is_replace ) {
			$this->set_bp_group_document_file( $doc->id, $doc->file );
		}

		$saved = $doc->save( false );

		if ( ! $saved ) {
			// Roll back the replacement, so that the doc still points to its old file.
			if ( $is_replace ) {
				$this->set_bp_group_document_file( $doc->id, $old_file );

				if ( $file_path && file_exists( $file_path ) ) {
					unlink( $file_path );
				}
			}

			return $retval;
		}

		// The old file is no longer referenced by the document, so remove it.
		if ( $old_file_path && $old_file_path !== $file_path && file_exists( $old_file_path ) ) {
			unlink( $old_file_path );
		}

		do_action( 'bp_group_documents_add_success', $doc );

		if ( ! empty( $params['folder'] ) ) {
			// Handle folder as an array (new behavior) or convert single value to array
			$folders = is_array( $params['folder'] ) ? $params['folder'] : [ $params['folder'] ];
			
			// Filter out '_addNew' if present and add newFolderTitle if provided
			$folders = array_filter( $folders, function( $folder ) {
				return '_addNew' !== $folder;
			} );
			
			if ( ! empty( $params['newFolderTitle'] ) ) {
				$folders[] = $params['newFolderTitle'];
			}
			
			$term_ids = [];
			foreach ( $folders as $folder_name ) {
				$gd_category = get_term_by( 'name', $folder_name, 'group-documents-category' );

				if ( ! $gd_category ) {
					$term_info = wp_insert_term( $folder_name, 'group-documents-category' );
					$term_id   = $term_info['term_id'];
				} else {
					$term_id = $gd_category->term_id;
				}
				
				$term_ids[] = $term_id;
			}

			wp_set_object_terms( $doc->id, $term_ids, 'group-documents-category' );
		} else {
			wp_set_object_terms( $doc->id, [], 'group-documents-category' );
		}

		// Resync.
		BuddyPressGroupDocumentsSync::sync_to_library( $doc->id );

		$retval['success'] = true;

		if ( $item_id ) {
			$retval['message'] = 'Your update was successful.';
		} else {
			$retval['message'] = 'Your file was uploaded successfully.';
		}

		return $retval;
	}

	/**
	 * Validates an uploaded file for a BP Group Document.
	 *
	 * The extension must be in the bp-group-documents whitelist, must not be in our
	 * list of always-forbidden extensions, and the file contents must match the extension.
	 *
	 * @param array $file_params Item from $_FILES.
	 * @return string|\WP_Error Sanitized file basename on success.
	 */
	protected function validate_bp_group_document_upload( $file_params ) {
		$invalid_type = new \WP_Error( 'invalid_file_type', 'The type of document submitted is not allowed.' );

		if ( empty( $file_params['name'] ) || empty( $file_params['tmp_name'] ) || ! is_uploaded_file( $file_params['tmp_name'] ) ) {
			return new \WP_Error( 'no_file', 'There was a problem; no file was found for the upload.' );
		}

		// sanitize_file_name() also neutralizes inner extensions, eg 'foo.php.jpg' => 'foo.php_.jpg'.
		$basename  = sanitize_file_name( wp_basename( $file_params['name'] ) );
		$extension = strtolower( pathinfo( $basename, PATHINFO_EXTENSION ) );
		if ( ! $extension ) {
			return $invalid_type;
		}

		// These can execute on the server or in the browser when served from the uploads directory.
		$forbidden_extensions = [ 'php', 'php3', 'php4', 'php5', 'php7', 'php8', 'phps', 'pht', 'phtml', 'phar', 'pl', 'py', 'cgi', 'asp', 'aspx', 'jsp', 'sh', 'exe', 'htaccess', 'htm', 'html', 'shtml', 'xhtml', 'xht', 'xml', 'svg', 'svgz', 'js', 'mjs', 'swf' ];
		if ( in_array( $extension, $forbidden_extensions, true ) ) {
			return $invalid_type;
		}

		$valid_formats = get_option( 'bp_group_documents_valid_file_formats' );
		$valid_formats = array_filter( array_map( 'trim', explode( ',', strtolower( (string) $valid_formats ) ) ) );
		if ( ! in_array( $extension, $valid_formats, true ) ) {
			return $invalid_type;
		}

		// Restrict the mime map to whitelisted extensions, and verify the file contents match.
		$mimes = [];
		foreach ( wp_get_mime_types() as $exts => $mime ) {
			if ( array_intersect( explode( '|', $exts ), $valid_formats ) ) {
				$mimes[ $exts ] = $mime;
			}
		}

		$check = wp_check_filetype_and_ext( $file_params['tmp_name'], $basename, $mimes );
		if ( empty( $check['ext'] ) || empty( $check['type'] ) ) {
			return $invalid_type;
		}

		if ( ! empty( $check['proper_filename'] ) ) {
			$basename = $check['proper_filename'];
		}

		return $basename;
	}

	protected function delete_bp_group_document( $item_id ) {
		global $wpdb, $bp;

		$retval = [
			'success' => false,
			'message' => '',
		];

		$item   = new Item( $item_id );
		$doc_id = $item->get_source_item_id();

		// Reproduce logic here because in the plugin there's a hardcoded permission check.
		$doc = new BP_Group_Documents( $doc_id );

		/** This action is documented in /buddypress-group-documents/index.php */
		do_action( 'bp_group_documents_data_before_delete', $doc );

		if ( $doc->file && file_exists( $doc->get_path(1) ) ) {
			@unlink( $doc->get_path(1) );
		}

		$deleted = $wpdb->query( $wpdb->prepare( "DELETE FROM {$bp->group_documents->table_name} WHERE id = %d", $doc_id ) );

		if ( $deleted ) {
			/** This action is documented in /buddypress-group-documents/index.php */
			do_action( 'bp_group_documents_delete_success', $doc );

			$retval['success'] = true;
			$retval['message'] = 'Your file has been successfully deleted.';
		}

		return $retval;
	}

	protected function delete_bp_doc( $item_id ) {
		global $wpdb, $bp;

		$retval = [
			'success' => false,
			'message' => '',
		];

		$item   = new Item( $item_id );
		$doc_id = $item->get_source_item_id();

		$trashed = bp_docs_trash_doc( $doc_id );

		if ( $trashed ) {
			$retval['success'] = true;
			$retval['message'] = 'Your doc has been successfully deleted.';
		}

		return $retval;
	}

	protected function save_bp_doc( $params ) {
		$create_args = [
			'title'     => $params['title'],
			'content'   => $params['content'],
			'author_id' => get_current_user_id(),
			'group_id'  => $params['groupId'],
			'parent_id' => isset( $params['parent']['code'] ) ? intval( $params['parent']['code'] ) : 0,
		];

		$item_id = ! empty( $params['itemId'] ) ? (int) $params['itemId'] : null;
		$doc_id  = null;
		if ( $item_id ) {
			$item   = new Item( $item_id );
			$doc_id = $item->get_source_item_id();
		}

		if ( $doc_id ) {
			$create_args['doc_id'] = $doc_id;
		}

		$docs_query = new BP_Docs_Query();
		$created    = $docs_query->save( $create_args );

		$retval = [
			'success' => false,
			'message' => '',
		];

		if ( empty( $created['doc_id'] ) ) {
			return $retval;
		}

		$retval['success'] = true;
		$retval['message'] = $doc_id ? 'Your doc was edited successfully' : 'Your doc was created successfully';

		$folders = [];
		if ( ! empty( $params['folder'] ) ) {
			// Handle folder as an array (new behavior) or convert single value to array
			$folders = is_array( $params['folder'] ) ? $params['folder'] : [ $params['folder'] ];
			
			// Filter out '_addNew' if present and add newFolderTitle if provided
			$folders = array_filter( $folders, function( $folder ) {
				return '_addNew' !== $folder;
			} );
			
			if ( ! empty( $params['newFolderTitle'] ) ) {
				$folders[] = $params['newFolderTitle'];
			}
		}

		if ( ! empty( $folders ) ) {
			$library_item = BuddyPressDocsSync::get_library_item_from_source_item_id( $created['doc_id'], $params['groupId'] );
			$library_item->set_folders( $folders );
			$library_item->save();
		}

		return $retval;
	}

	/**
	 * Permission check for getting item.
	 *
	 * @param WP_REST_Request $request
	 * @return bool
	 */
	public function get_items_permissions_check( $request ) {
		$group_id = $request->get_param( 'groupId' );

		// Only group-specific items for now.
		if ( ! $group_id ) {
			return false;
		}

		$group = groups_get_group( $group_id );

		if ( ! $group->id ) {
			return false;
		}

		if ( current_user_can( 'bp_moderate' ) ) {
			return true;
		}

		if ( 'public' === $group->status ) {
			return true;
		}

		return groups_is_user_member( get_current_user_id(), $group_id );
	}

	/**
	 * Gets a list of library items.
	 *
	 * @param WP_REST_Request $request
	 * @return WP_REST_Response
	 */
	public function get_items( $request ) {
		$params = $request->get_params();

		$group_id = $params['groupId'];

		$results = Query::get_for_endpoint(
			[
				'group_id' => $group_id,
			]
		);

		return rest_ensure_response( [
			'success' => true,
			'results' => $results,
		] );
	}

	/**
	 * Creates an activity item for a new library item.
	 *
	 * @param \CAC\GroupLibrary\LibraryItem\Item $library_item
	 */
	public function create_activity_item( $library_item ) {
		switch ( $library_item->get_item_type() ) {
			case 'external_link':
				$action_format    = '%1$s added a new link to the <a href="%2$s">library</a> of the group %3$s.';
				$activity_content = sprintf( '<a href="%1$s">%2$s</a>', esc_url( $library_item->get_url() ), esc_html( $library_item->get_title() ) );
				break;

			case 'bp_group_document':
				$action_format = '%1$s uploaded a new file to the <a href="%2$s">library</a> of the group %3$s.';
				break;

			case 'bp_doc':
				$action_format = '%1$s created a new doc in the <a href="%2$s">library</a> of the group %3$s.';
				break;

			default:
				return;
		}

		$group = groups_get_group( [ 'group_id' => $library_item->get_group_id() ] );

		$action = sprintf(
			$action_format,
			bp_core_get_userlink( $library_item->get_user_id() ),
			esc_url( bp_get_group_url( $library_item->get_group_id() ) . cac_group_library()->get_prop( 'nav_slug' ) ),
			sprintf( '<a href="%s">%s</a>', esc_url( bp_get_group_url( $library_item->get_group_id() ) ), bp_get_group_name( $library_item->get_group_id() ) )
		);

		$activity_args = [
			'user_id'           => $library_item->get_user_id(),
			'action'            => $action,
			'content'           => isset( $activity_content ) ? $activity_content : '',
			'component'         => 'groups',
			'type'              => 'group_library_item_created',
			'item_id'           => $library_item->get_group_id(),
			'secondary_item_id' => $library_item->get_id(),
			'recorded_time'     => $library_item->get_date_modified(),
			'hide_sitewide'     => 'public' !== $group->status ? 1 : 0,
		];

		add_filter( 'ass_this_activity_is_important', '__return_true' );

		bp_activity_add( $activity_args );
	}

	protected function silence_update() {
		add_action( 'bp_ass_send_activity_notification_for_user', '__return_false', 100 );
		add_action( 'bp_ges_add_to_digest_queue_for_user', '__return_false', 100 );
	}
}
