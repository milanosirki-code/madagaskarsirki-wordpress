<?php
/**
 * Plugin Name: Madagaskar KOP Koltuk Okuyucu (geçici)
 * Description: KING OF POP koltuk planı (21805) dosyalarını ve Tickera Seating Charts kaynağını yalnız yöneticiye salt okunur gösterir. İş bitince kaldırılacak.
 * Version: 0.2.0
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

function mdg_kop_can() {
	return current_user_can( 'manage_options' ) ? true : new WP_Error( 'mdg_kop_forbidden', 'Yönetici yetkisi gerekir.' );
}

function mdg_kop_allowed_path( $path ) {
	$real = realpath( $path );
	if ( ! $real || ! is_file( $real ) ) { return false; }
	foreach ( array( WP_CONTENT_DIR . '/uploads', WP_CONTENT_DIR . '/plugins' ) as $root ) {
		$r = realpath( $root );
		if ( $r && strpos( $real, $r . DIRECTORY_SEPARATOR ) === 0 ) { return $real; }
	}
	return false;
}

function mdg_kop_find( $input ) {
	$name = isset( $input['name'] ) ? sanitize_file_name( $input['name'] ) : '21805';
	$out  = array();
	foreach ( array( WP_CONTENT_DIR . '/uploads', WP_CONTENT_DIR . '/plugins' ) as $root ) {
		$it = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $root, FilesystemIterator::SKIP_DOTS ) );
		$n = 0;
		foreach ( $it as $f ) {
			if ( ++$n > 400000 ) { break; }
			$b = $f->getFilename();
			if ( strpos( $b, $name ) !== false && ( substr( $b, -5 ) === '.tcsm' || ! empty( $input['any_ext'] ) ) ) {
				$out[] = array( 'path' => $f->getPathname(), 'size' => $f->getSize(), 'sha256' => hash_file( 'sha256', $f->getPathname() ), 'mtime' => gmdate( 'c', $f->getMTime() ) );
			}
		}
	}
	$meta = array();
	foreach ( get_post_meta( 21805 ) as $k => $v ) { $meta[ $k ] = array_map( function( $x ) { return strlen( $x ) > 4000 ? substr( $x, 0, 4000 ) . '…(' . strlen( $x ) . ')' : $x; }, $v ); }
	$p = get_post( 21805 );
	return array( 'files' => $out, 'post' => $p ? array( 'status' => $p->post_status, 'type' => $p->post_type, 'content_len' => strlen( $p->post_content ) ) : null, 'meta' => $meta );
}

function mdg_kop_read( $input ) {
	$path = mdg_kop_allowed_path( isset( $input['path'] ) ? $input['path'] : '' );
	if ( ! $path ) { return new WP_Error( 'mdg_kop_path', 'İzin verilmeyen veya bulunamayan dosya.' ); }
	$off = isset( $input['offset'] ) ? max( 0, (int) $input['offset'] ) : 0;
	$len = isset( $input['length'] ) ? min( 120000, max( 1, (int) $input['length'] ) ) : 60000;
	if ( ! empty( $input['lines'] ) ) {
		$all = file( $path );
		$a = max( 1, (int) $input['lines'][0] ); $z = min( count( $all ), (int) $input['lines'][1] );
		$txt = '';
		for ( $i = $a; $i <= $z; $i++ ) { $txt .= $i . ': ' . $all[ $i - 1 ]; }
		return array( 'path' => $path, 'total_lines' => count( $all ), 'text' => $txt );
	}
	$data = file_get_contents( $path, false, null, $off, $len );
	return array( 'path' => $path, 'size' => filesize( $path ), 'offset' => $off, 'returned' => strlen( $data ), 'base64' => base64_encode( $data ) );
}

function mdg_kop_grep( $input ) {
	$dir = realpath( WP_CONTENT_DIR . '/plugins/' . sanitize_file_name( $input['plugin_dir'] ) );
	if ( ! $dir || strpos( $dir, realpath( WP_CONTENT_DIR . '/plugins' ) ) !== 0 ) { return new WP_Error( 'mdg_kop_dir', 'Dizin yok.' ); }
	$pat = (string) $input['pattern']; $hits = array();
	$it = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $dir, FilesystemIterator::SKIP_DOTS ) );
	foreach ( $it as $f ) {
		if ( ! preg_match( '/\.(php|js)$/', $f->getFilename() ) || strpos( $f->getPathname(), '.min.js' ) !== false ) { continue; }
		foreach ( file( $f->getPathname() ) as $i => $line ) {
			if ( stripos( $line, $pat ) !== false ) { $hits[] = $f->getPathname() . ':' . ( $i + 1 ) . ': ' . trim( substr( $line, 0, 220 ) ); if ( count( $hits ) >= 150 ) { break 2; } }
		}
	}
	return array( 'hits' => $hits );
}

add_action( 'wp_abilities_api_categories_init', function() {
	if ( function_exists( 'wp_register_ability_category' ) ) {
		wp_register_ability_category( 'madagaskar-kop', array( 'label' => 'KING OF POP koltuk (geçici)', 'description' => 'KING OF POP numaralı koltuk kurulumu için geçici salt okunur araçlar.' ) );
	}
} );

add_action( 'wp_abilities_api_init', function() {
	if ( ! function_exists( 'wp_register_ability' ) ) { return; }
	$read = array( 'annotations' => array( 'readonly' => true, 'destructive' => false, 'idempotent' => true ), 'public' => true );
	$obj  = array( 'type' => 'object' );
	wp_register_ability( 'madagaskar/kop-find', array(
		'label' => 'KOP koltuk dosyalarını bul', 'description' => '21805 adlı .tcsm dosyalarını, boyut/SHA-256 ve 21805 kayıt metasını salt okunur listeler.',
		'category' => 'madagaskar-kop',
		'input_schema' => array( 'type' => 'object', 'properties' => array( 'name' => array( 'type' => 'string' ), 'any_ext' => array( 'type' => 'boolean' ) ) ),
		'output_schema' => $obj, 'execute_callback' => 'mdg_kop_find', 'permission_callback' => 'mdg_kop_can', 'meta' => $read,
	) );
	wp_register_ability( 'madagaskar/kop-read', array(
		'label' => 'KOP dosya oku', 'description' => 'uploads veya plugins altındaki tek dosyayı base64 parça ya da satır aralığı olarak salt okunur döndürür.',
		'category' => 'madagaskar-kop',
		'input_schema' => array( 'type' => 'object', 'properties' => array( 'path' => array( 'type' => 'string' ), 'offset' => array( 'type' => 'integer' ), 'length' => array( 'type' => 'integer' ), 'lines' => array( 'type' => 'array', 'items' => array( 'type' => 'integer' ) ) ), 'required' => array( 'path' ) ),
		'output_schema' => $obj, 'execute_callback' => 'mdg_kop_read', 'permission_callback' => 'mdg_kop_can', 'meta' => $read,
	) );
	wp_register_ability( 'madagaskar/kop-grep', array(
		'label' => 'KOP eklenti kaynağında ara', 'description' => 'Bir eklenti dizininde php/js satırlarında metin arar (salt okunur).',
		'category' => 'madagaskar-kop',
		'input_schema' => array( 'type' => 'object', 'properties' => array( 'plugin_dir' => array( 'type' => 'string' ), 'pattern' => array( 'type' => 'string' ) ), 'required' => array( 'plugin_dir', 'pattern' ) ),
		'output_schema' => $obj, 'execute_callback' => 'mdg_kop_grep', 'permission_callback' => 'mdg_kop_can', 'meta' => $read,
	) );
} );

/* ---- 0.2.0: yerleşimi uygula / geri al (yalnız 21805) ---- */
const MDG_KOP_ORIG  = array( '21805.tcsm' => 'f4f0b0464510d2c432168c8d8a9727932d1d571b83fefd3ad82721c92d1271b3', '21805-front.tcsm' => '9a6e3a5a48d16a857f1b3fd70dfa74c5d5a4cbc10a2bfbfa0dbaba1c11dcb507' );
const MDG_KOP_NEW   = array( '21805.tcsm' => '8b55be821c56b99f0f6a81cf6df14689d45e66be31a6365c247addbd2c126a99', '21805-front.tcsm' => 'fd36e1354c5571b9a89a57085d87d023f9336589e0046bfc9315d23a472d2c71' );

function mdg_kop_apply( $input ) {
	$mode = isset( $input['mode'] ) ? $input['mode'] : 'apply';
	$up   = wp_upload_dir(); $dir = $up['basedir'] . '/tc-seating-charts';
	$bak  = $dir . '/yedek-kop';
	$src  = __DIR__ . '/data';
	if ( get_post_type( 21805 ) !== 'tc_seat_charts' ) { return new WP_Error( 'mdg_kop_post', '21805 koltuk planı değil.' ); }
	$status_before = get_post_status( 21805 );
	$report = array( 'mode' => $mode, 'status_before' => $status_before );
	if ( $mode === 'apply' ) {
		foreach ( MDG_KOP_ORIG as $f => $sha ) {
			$cur = hash_file( 'sha256', "$dir/$f" );
			if ( $cur !== $sha && $cur !== MDG_KOP_NEW[ $f ] ) { return new WP_Error( 'mdg_kop_changed', "$f beklenmedik şekilde değişmiş ($cur). İşlem yapılmadı." ); }
			if ( hash_file( 'sha256', "$src/orijinal-$f" ) !== $sha || hash_file( 'sha256', "$src/new-$f" ) !== MDG_KOP_NEW[ $f ] ) { return new WP_Error( 'mdg_kop_src', 'Paket dosyası doğrulanamadı.' ); }
		}
		if ( ! is_dir( $bak ) ) { wp_mkdir_p( $bak ); }
		foreach ( MDG_KOP_ORIG as $f => $sha ) {
			if ( ! file_exists( "$bak/$f" ) ) { copy( "$src/orijinal-$f", "$bak/$f" ); }
			copy( "$src/new-$f", "$dir/$f" ); @chmod( "$dir/$f", 0644 );
			$report['files'][ $f ] = array( 'sha256' => hash_file( 'sha256', "$dir/$f" ), 'ok' => hash_file( 'sha256', "$dir/$f" ) === MDG_KOP_NEW[ $f ], 'backup_sha' => hash_file( 'sha256', "$bak/$f" ) );
		}
		update_post_meta( 21805, 'tc_ticket_types', '21887,21892' );
	} elseif ( $mode === 'restore' ) {
		foreach ( MDG_KOP_ORIG as $f => $sha ) {
			copy( "$src/orijinal-$f", "$dir/$f" );
			$report['files'][ $f ] = array( 'ok' => hash_file( 'sha256', "$dir/$f" ) === $sha );
		}
		update_post_meta( 21805, 'tc_ticket_types', '' );
	} else { return new WP_Error( 'mdg_kop_mode', 'mode apply|restore olmalı.' ); }
	delete_transient( 'tc_seat_chart_floor_html_21805' );
	delete_transient( 'tc_seat_chart_floor_html_front_21805' );
	$report['status_after']    = get_post_status( 21805 );
	$report['tc_ticket_types'] = get_post_meta( 21805, 'tc_ticket_types', true );
	$report['event_name']      = get_post_meta( 21805, 'event_name', true );
	return $report;
}

add_action( 'wp_abilities_api_init', function() {
	if ( ! function_exists( 'wp_register_ability' ) ) { return; }
	wp_register_ability( 'madagaskar/kop-apply', array(
		'label' => 'KOP koltuk yerleşimini uygula / geri al',
		'description' => '21805 koltuk planına doğrulanmış yeni yerleşimi (4 blok, koridorlar, 928 Standart + 66 VIP atama, etiketler) yazar; önce orijinal dosyaları yedekler. restore ile orijinale döner. Planın taslak durumunu değiştirmez.',
		'category' => 'madagaskar-kop',
		'input_schema' => array( 'type' => 'object', 'properties' => array( 'mode' => array( 'type' => 'string', 'enum' => array( 'apply', 'restore' ) ) ), 'required' => array( 'mode' ) ),
		'output_schema' => array( 'type' => 'object' ), 'execute_callback' => 'mdg_kop_apply', 'permission_callback' => 'mdg_kop_can',
		'meta' => array( 'annotations' => array( 'readonly' => false, 'destructive' => true, 'idempotent' => true ), 'public' => true ),
	) );
} );
