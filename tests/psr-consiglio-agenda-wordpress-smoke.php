<?php
/** Run on an isolated WordPress installation with the theme active: wp eval-file <this-file>. */
if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
    return;
}

$assert = static function ( $condition, $message ) {
    if ( ! $condition ) {
        throw new RuntimeException( $message );
    }
};
$request = static function ( $suffix = '', $query = array(), $method = 'GET' ) {
    $request = new WP_REST_Request( $method, '/psr/v1/consiglio-comunale' . $suffix );
    $request->set_query_params( $query );
    return rest_do_request( $request );
};
$created = array();
$create = static function ( $title, $date, $extra = array(), $meta = array() ) use ( &$created ) {
    $id = wp_insert_post( array_merge( array(
        'post_title' => $title, 'post_type' => 'consiglio', 'post_status' => 'publish',
    ), $extra ), true );
    if ( is_wp_error( $id ) || ! $id ) {
        throw new RuntimeException( 'Cannot create council session fixture.' );
    }
    $created[] = $id;
    if ( $date !== null ) {
        $meta['data'] = strtotime( $date . ' 00:00:00 UTC' );
    }
    foreach ( $meta as $key => $value ) {
        update_post_meta( $id, '_dci_consiglio_' . $key, $value );
    }
    return $id;
};

// CMB2's setter without resave changes the in-memory option for this process only.
$options = cmb2_options( 'dci_options' );
$switch = 'ck_portaleElencoConsigliComunali';
$original_options = $options->get_options();
$user_id = get_current_user_id();
$timezone = static function () { return 'Europe/Rome'; };
add_filter( 'pre_option_timezone_string', $timezone );
add_filter( 'members_content_permissions_enabled', '__return_true', PHP_INT_MAX );
wp_set_current_user( 0 );

try {
    $assert( post_type_exists( 'consiglio' ), 'The council CPT is missing.' );
    $first = $create( 'Consiglio di prova A', '2027-03-28', array(), array(
        'ora_inizio' => '9:05', 'ora_fine' => '12:15', 'descrizione_breve' => 'Seduta di prova',
        'ordini_giorno' => '<p>Approvazione bilancio</p><p>Comunicazioni</p>',
        'link_streaming' => 'https://stream.example.org/consiglio',
    ) );
    $second = $create( 'Consiglio di prova B', '2027-03-28', array(), array(
        'ora_inizio' => '00:00', 'ora_fine' => '25:00', 'link_streaming' => 'javascript:void(0)',
    ) );
    $third = $create( 'Consiglio di prova C', '2027-03-29' );
    $create( 'Prima del periodo', '2027-03-27' );
    $create( 'Dopo il periodo', '2027-03-30' );
    $hidden = array(
        $create( 'Bozza', '2027-03-28', array( 'post_status' => 'draft' ) ),
        $create( 'Riservato', '2027-03-28', array( 'post_status' => 'private' ) ),
        $create( 'Protetto', '2027-03-28', array( 'post_password' => 'test-fixture' ) ),
        $create( 'Senza data', null ),
        $create( 'Data azzerata', null, array(), array( 'data' => '0' ) ),
        $create( 'Tipo differente', '2027-03-28', array( 'post_type' => 'post' ) ),
    );
    $restricted = array();
    if ( function_exists( 'members_can_user_view_post' ) ) {
        foreach ( array( '_members_access_role', '_role' ) as $role_key ) {
            $id = $create( 'Solo amministratori ' . $role_key, '2027-03-28' );
            add_post_meta( $id, $role_key, 'administrator' );
            $restricted[] = $id;
        }
        $hidden = array_merge( $hidden, $restricted );
    }
    $range = array( 'dal' => '2027-03-28', 'al' => '2027-03-29', 'per_page' => 2 );
    $options->update( $switch, 'false' );
    $response = $request( '', $range );
    $data = $response->get_data();
    $assert( $response->get_status() === 200 && $data['enabled'] === false && $data['items'] === array(), 'Disabled module exposed calendar data.' );
    $assert( $request( '/' . $first )->get_status() === 404, 'Disabled module exposed a council detail.' );

    $options->update( $switch, 'true' );
    $response = $request( '', $range );
    $data = $response->get_data();
    $assert( $response->get_status() === 200 && $data['enabled'] === true && $data['schema_version'] === 1, 'Missing calendar schema.' );
    $assert( $data['dal'] === $range['dal'] && $data['al'] === $range['al'] && $data['timezone'] === 'Europe/Rome', 'Wrong calendar window or timezone.' );
    $assert( $data['page'] === 1 && $data['pages'] === 2 && array_column( $data['items'], 'id' ) === array( $first, $second ), 'Unstable pagination or hidden sessions included.' );
    $one = $data['items'][0];
    $two = $data['items'][1];
    $assert( $one['titolo'] === 'Consiglio di prova A' && $one['descrizione_breve'] === 'Seduta di prova' && $one['url'] === get_permalink( $first ), 'Title, summary or permalink is missing.' );
    $assert( $one['data'] === '2027-03-28' && $one['ora_inizio'] === '09:05' && $one['ora_fine'] === '12:15', 'Meeting date or wall time shifted on DST change.' );
    $assert( $two['ora_inizio'] === '00:00' && $two['ora_fine'] === null, 'Midnight or malformed time handled incorrectly.' );
    $assert( ! array_key_exists( 'ordine_del_giorno', $one ) && ! array_key_exists( 'url_streaming', $one ), 'Collection should contain summaries.' );
    $data = $request( '', $range + array( 'page' => 2 ) )->get_data();
    $assert( array_column( $data['items'], 'id' ) === array( $third ) && $data['items'][0]['ora_inizio'] === null && $data['items'][0]['ora_fine'] === null, 'End date was excluded or an unknown time was invented.' );

    $data = $request( '/' . $first )->get_data();
    $assert( $data['id'] === $first && preg_match( '/Approvazione bilancio\s*\n\s*Comunicazioni/u', $data['ordine_del_giorno'] ) && $data['url_streaming'] === 'https://stream.example.org/consiglio', 'Details lost paragraphs or the streaming URL.' );
    $assert( $request( '/' . $second )->get_data()['url_streaming'] === null, 'Unexpected streaming URL scheme returned.' );
    foreach ( $hidden as $id ) {
        $assert( $request( '/' . $id )->get_status() === 404, 'A non-public or undated post has a public calendar detail.' );
    }
    $response = $request( '/' . $hidden[0], array( 'id' => $first ) );
    $assert( $response->get_status() >= 400, 'The query string overrode the path ID.' );
    $response = $request( '/' . $first, array( 'id' => $second ) );
    $assert( $response->get_status() >= 400 || $response->get_data()['id'] === $first, 'A different public session replaced the path ID.' );

    if ( $restricted ) {
        $administrators = get_users( array( 'role' => 'administrator', 'number' => 1, 'fields' => 'ID' ) );
        $assert( (bool) $administrators, 'An administrator is needed for the Members checks.' );
        wp_set_current_user( $administrators[0] );
        foreach ( $restricted as $id ) {
            $assert( $request( '/' . $id )->get_status() === 404, 'The public detail changed for an authenticated administrator.' );
        }
        $items = $request( '', array_merge( $range, array( 'per_page' => 50 ) ) )->get_data()['items'];
        $assert( array_column( $items, 'id' ) === array( $first, $second, $third ), 'The public list changed for an authenticated administrator.' );
        wp_set_current_user( 0 );
    }

    $one_bound = $request( '', array( 'dal' => '2027-03-28' ) )->get_data();
    $assert( $one_bound['dal'] === '2027-03-28' && $one_bound['al'] === '2027-04-26', 'A start-only range must include 30 days.' );
    $one_bound = $request( '', array( 'al' => '2027-03-28' ) )->get_data();
    $assert( $one_bound['dal'] === '2027-02-27' && $one_bound['al'] === '2027-03-28', 'An end-only range must include 30 days.' );

    $today = current_datetime()->setTime( 0, 0 );
    $default = $request()->get_data();
    $assert( $default['dal'] === $today->format( 'Y-m-d' ) && $default['al'] === $today->modify( '+29 days' )->format( 'Y-m-d' ), 'The default window is not 30 inclusive site-local dates.' );
    $invalid = array(
        array( 'dal' => '2027-02-30' ), array( 'dal' => array( '2027-03-28' ) ),
        array( 'dal' => '2027-03-28', 'al' => '2027-03-27' ),
        array( 'dal' => '2027-01-01', 'al' => '2028-01-03' ),
        array( 'page' => 0 ), array( 'per_page' => 51 ),
    );
    foreach ( $invalid as $query ) {
        $assert( $request( '', $query )->get_status() === 400, 'Invalid filter accepted: ' . wp_json_encode( $query ) );
    }
    $assert( $request( '', array(), 'POST' )->get_status() >= 400, 'Unexpected writable endpoint.' );
    WP_CLI::success( 'Council agenda REST integration passed.' );
} finally {
    foreach ( $created as $id ) {
        wp_delete_post( $id, true );
    }
    if ( array_key_exists( $switch, $original_options ) ) {
        $options->update( $switch, $original_options[ $switch ] );
    } else {
        $options->remove( $switch );
    }
    remove_filter( 'pre_option_timezone_string', $timezone );
    remove_filter( 'members_content_permissions_enabled', '__return_true', PHP_INT_MAX );
    wp_set_current_user( $user_id );
}
