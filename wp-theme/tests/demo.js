/**
 * Тест шага 6.1 — полный демо-контент (ТЗ, раздел 17): `wp trust demo import` и `wp trust demo remove`.
 *
 * Запуск: node wp-theme/tests/demo.js
 *
 * Проверяет полноту демо (не меньше 21 статьи и 21 вопроса с ответами, 9 кейсов с разделами и
 * командой, отзывы, сотрудники, вакансии, все страницы меню открываются, страницы услуг без макета —
 * с набором блоков «Услуги» и заглушками, alt у всех картинок, постоянные даты), повторный импорт
 * без дублей, `demo remove` (удаляет только демо, оставляет свои записи и изменённые вручную
 * демо-записи; главная снова показывает записи) и импорт после удаления — сайт снова такой же.
 * Стенд после теста — с демо, импортированным заново.
 */

const { URL, check, finish, clearLog, checkLog, wp } = require( './lib' );

const evalJson = ( php ) => JSON.parse( wp( 'eval', php ) );

// Количества: демо-записей / всех по типам, термины, меню, авторы, комментарии, «Чтение», бренд.
const COUNTS = `
	$out = array();
	foreach ( array( 'post', 'question', 'case', 'review', 'team', 'vacancy', 'page', 'attachment', 'nav_menu_item' ) as $t ) {
		$out[ $t ] = array(
			// Демо-записи без скрытых «Проверки оформления» и «Всех блоков» (статус «Личное», demo/checks.php).
			count( get_posts( array( 'post_type' => $t, 'post_status' => array( 'publish', 'pending', 'draft', 'future', 'inherit' ), 'posts_per_page' => -1, 'fields' => 'ids', 'meta_key' => Trust\\Demo\\Importer::META_ID ) ) ),
			count( get_posts( array( 'post_type' => $t, 'post_status' => 'any', 'posts_per_page' => -1, 'fields' => 'ids' ) ) ),
		);
	}
	$out['hidden'] = count( get_posts( array( 'post_type' => array( 'post', 'question', 'case', 'page' ), 'post_status' => 'private', 'posts_per_page' => -1, 'fields' => 'ids', 'meta_key' => Trust\\Demo\\Importer::META_ID ) ) );
	foreach ( array( 'category', 'post_tag', 'service_type', 'industry', 'department', 'question_topic', 'nav_menu' ) as $tx ) {
		$out[ $tx ] = count( get_terms( array( 'taxonomy' => $tx, 'hide_empty' => false, 'fields' => 'ids' ) ) );
	}
	$out['authors']  = count( get_users( array( 'role' => 'author', 'fields' => 'ID' ) ) );
	$out['comments'] = (int) get_comments( array( 'count' => true, 'status' => 'all' ) );
	$out['front']    = get_option( 'show_on_front' );
	$out['brand']    = (string) Trust\\Settings::get( 'company_brand' );
	echo wp_json_encode( $out );
`;
const counts = () => evalJson( COUNTS );
const created = ( log ) => [ ...log.matchAll( /создано (\d+)/g ) ].map( ( m ) => Number( m[ 1 ] ) );

/** Адреса пунктов демо-меню (шапка и подвал) — путь без адреса сайта. */
const menuUrls = () => evalJson( `
	$urls = array();
	foreach ( wp_get_nav_menus() as $menu ) {
		foreach ( (array) wp_get_nav_menu_items( $menu ) as $item ) {
			$urls[] = wp_parse_url( $item->url, PHP_URL_PATH );
		}
	}
	echo wp_json_encode( array_values( array_unique( array_filter( $urls ) ) ) );
` );

/** Ответы сервера по адресам: адрес => код. */
async function statuses( paths ) {
	const out = {};
	for ( const p of paths ) {
		const res = await fetch( `${ URL }${ p }` );
		await res.text();
		out[ p ] = res.status;
	}
	return out;
}

( async () => {
	clearLog();
	const mine = [];
	// Демо удалено и ещё не импортировано заново (тест упал посередине) — импортировать в finally.
	let gone = false;
	try {
		// ===== Полнота демо =====
		const c = counts();
		check( 'Статьи (не меньше 21, есть пагинация блога), вопросы, 9 кейсов, отзывы, сотрудники, вакансии — все демо',
			c.post[ 0 ] >= 21 && c.question[ 0 ] >= 21 && 9 === c.case[ 0 ] && c.review[ 0 ] >= 9 && 15 === c.team[ 0 ] && c.vacancy[ 0 ] >= 3,
			JSON.stringify( c ) );
		check( 'Скрытые записи «Проверка оформления» (статья, ответ, кейс, документ, страница) и «Все блоки» — 6, статус «Личное»', 6 === c.hidden, String( c.hidden ) );
		const content = evalJson( `
			$q = get_posts( array( 'post_type' => 'question', 'posts_per_page' => -1 ) );
			$cases = get_posts( array( 'post_type' => 'case', 'posts_per_page' => -1 ) );
			$posts = get_posts( array( 'post_type' => 'post', 'posts_per_page' => -1 ) );
			$imgs = get_posts( array( 'post_type' => 'attachment', 'post_status' => 'any', 'posts_per_page' => -1, 'fields' => 'ids', 'meta_key' => Trust\\Demo\\Importer::META_ID ) );
			echo wp_json_encode( array(
				'published' => count( $q ),
				'answers'  => count( array_filter( $q, static fn( $p ) => '' !== trim( wp_strip_all_tags( $p->post_content ) ) && get_post_meta( $p->ID, 'trust_expert', true ) ) ),
				'sections' => count( array_filter( $cases, static fn( $p ) => has_block( 'trust/case-task', $p ) && has_block( 'trust/case-work', $p ) && has_block( 'trust/case-results', $p ) && has_block( 'trust/case-team', $p ) ) ),
				'teams'    => count( array_filter( $cases, static fn( $p ) => count( Trust\\Cases::members( $p->ID ) ) >= 2 ) ),
				'covers'   => count( array_filter( $posts, 'has_post_thumbnail' ) ) . '/' . count( array_filter( $cases, static fn( $p ) => Trust\\Cases_Grid::cover( $p->ID ) ) ),
				'noalt'    => count( array_filter( $imgs, static fn( $id ) => '' === trim( (string) get_post_meta( $id, '_wp_attachment_image_alt', true ) ) ) ),
				'images'   => count( $imgs ),
			) );
		` );
		check( 'Опубликованных вопросов с ответом и отвечающим специалистом — не меньше 21 (на странице вопросов есть пагинация), плюс вопрос «на утверждении»; у всех 9 кейсов — разделы («С чем пришёл клиент», «Что сделали», «Результат», «Кто работал») и команда',
			content.published >= 21 && content.answers === content.published && c.question[ 0 ] === content.published + 1 && 9 === content.sections && 9 === content.teams, JSON.stringify( content ) );
		check( 'Картинки: обложки у всех статей и кейсов, у всех демо-картинок есть alt (из макетов)',
			`${ c.post[ 0 ] }/9` === content.covers && 0 === content.noalt && content.images > 0, JSON.stringify( content ) );

		const service = evalJson( `
			$set = array_map( static fn( $b ) => is_array( $b ) ? $b[0] : $b, Trust\\Page_Types::all()['service']['blocks'] );
			$out = array();
			foreach ( get_pages( array( 'meta_key' => '_wp_page_template', 'meta_value' => 'templates/service.php' ) ) as $p ) {
				$names = array_values( array_filter( wp_list_pluck( parse_blocks( $p->post_content ), 'blockName' ) ) );
				$pos = -1;
				$ok = true;
				foreach ( $set as $name ) {
					$i = array_search( $name, array_slice( $names, $pos + 1 ), true );
					if ( false === $i ) { $ok = false; break; }
					$pos += $i + 1;
				}
				$out[ get_page_uri( $p ) ] = $ok;
			}
			echo wp_json_encode( $out );
		` );
		const without = Object.keys( service ).filter( ( p ) => ! service[ p ] );
		check( 'Страницы услуг без макета (Дизайн, Создание сайтов, GEO, Контекстная реклама, AI и др.) — с набором блоков типа «Услуга» по порядку (ТЗ, Приложение Б); своя подборка блоков — только у «SEO-продвижения» (блоки из макетов)',
			Object.keys( service ).length >= 13 && JSON.stringify( without ) === JSON.stringify( [ 'seo' ] ), JSON.stringify( service ) );
		const stub = await ( await fetch( `${ URL }/dizayn/` ) ).text();
		check( 'Заглушки страницы услуги видны на сайте: «Что входит в услугу», «Этапы работы», «Наши преимущества», «Частые вопросы», форма звонка, «Наш блог»',
			[ 'Что входит в услугу', '[Работа 1]', 'Этапы работы', 'Наши преимущества', 'Сколько стоит услуга?', 'Перезвоним и ответим на ваши вопросы', 'Наш блог' ].every( ( t ) => stub.includes( t ) ) );
		const auto = await ( await fetch( `${ URL }/portfolio/kontekstnaya-reklama-dlya-avtoservisa/` ) ).text();
		check( 'Кейс без макета: разделы с заглушками и «Кто работал над проектом» (2 специалиста), в карточке «О проекте» — команда',
			[ 'С чем пришёл клиент', '[Проблема 1', 'Что мешало росту', 'Что сделали', 'Что получилось за [N] месяцев', 'Кто работал над проектом', 'Команда проекта — 2 человека' ].every( ( t ) => auto.includes( t ) ) );

		const urls = menuUrls();
		const codes = await statuses( urls );
		const bad = Object.entries( codes ).filter( ( [ , s ] ) => 200 !== s );
		check( 'Все пункты демо-меню шапки и подвала (Приложение Б) ведут на страницы, которые открываются', urls.length >= 25 && 0 === bad.length, `${ urls.length } адресов; ${ JSON.stringify( bad ) }` );

		const dates = evalJson( `
			$p = get_page_by_path( 'robots-txt-proverka', OBJECT, 'post' );
			$times = array_unique( array_map( static fn( $x ) => substr( $x->post_date, 11 ), get_posts( array( 'post_type' => array( 'post', 'review' ), 'posts_per_page' => -1 ) ) ) );
			echo wp_json_encode( array( $p->post_date, Trust\\Demo\\Importer::days_ago( 1 ), array_values( $times ) ) );
		` );
		check( 'Даты демо-статей и отзывов — постоянные (от Importer::DATE_ANCHOR, 10:00), а не от дня и часа импорта',
			'2026-11-30 10:00:00' === dates[ 0 ] && dates[ 0 ] === dates[ 1 ] && JSON.stringify( dates[ 2 ] ) === JSON.stringify( [ '10:00:00' ] ), JSON.stringify( dates ) );

		// ===== Повторный импорт =====
		const again = wp( 'trust', 'demo', 'import' );
		const c2 = counts();
		check( 'Повторный импорт без --force: ничего не создаётся, количества те же (без дублей)',
			created( again ).every( ( n ) => 0 === n ) && JSON.stringify( c2 ) === JSON.stringify( c ), JSON.stringify( [ created( again ), c2 ] ) );

		// ===== Удаление =====
		// Свои записи (не демо) и демо-вакансия, изменённая вручную, должны остаться.
		const own = evalJson( `
			$page = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Своя страница 6.1', 'post_content' => 'Своё.' ) );
			$post = wp_insert_post( array( 'post_type' => 'post', 'post_status' => 'publish', 'post_title' => 'Своя статья 6.1', 'post_content' => 'Своё.' ) );
			$vac = get_posts( array( 'post_type' => 'vacancy', 'numberposts' => 1, 'meta_key' => Trust\\Demo\\Importer::META_ID ) )[0];
			wp_update_post( array( 'ID' => $vac->ID, 'post_title' => $vac->post_title . ' (изменено)' ) );
			echo wp_json_encode( array( 'page' => $page, 'post' => $post, 'vacancy' => $vac->ID, 'key' => explode( ':', get_post_meta( $vac->ID, Trust\\Demo\\Importer::META_ID, true ) )[1] ) );
		` );
		mine.push( own.page, own.post );
		gone = true;
		const removed = wp( 'trust', 'demo', 'remove' );
		const c3 = counts();
		const left = evalJson( `echo wp_json_encode( array( get_post_status( ${ own.page } ), get_post_status( ${ own.post } ), get_post_status( ${ own.vacancy } ) ) );` );
		check( 'demo remove: удалены демо-записи, страницы, картинки, термины, меню, демо-авторы, настройки; главная снова показывает записи',
			[ 'post', 'question', 'case', 'review', 'team', 'page', 'attachment' ].every( ( t ) => 0 === c3[ t ][ 0 ] ) && 0 === c3.hidden && 0 === c3.nav_menu && 0 === c3.service_type && '' === c3.brand && 'posts' === c3.front && /Демо-контент удалён/.test( removed ),
			JSON.stringify( c3 ) );
		check( 'demo remove не трогает свои записи и оставляет демо-запись, изменённую вручную (в выводе — «Оставлены (изменены вручную)»)',
			'publish' === left[ 0 ] && 'publish' === left[ 1 ] && 'publish' === left[ 2 ] && 1 === c3.vacancy[ 0 ] && removed.includes( `vacancy:${ own.key }` ),
			JSON.stringify( [ left, c3.vacancy ] ) );

		// ===== Импорт после удаления =====
		wp( 'trust', 'demo', 'import', `--force=${ own.key }` );
		gone = false;
		const c4 = counts();
		const same = Object.keys( c ).filter( ( k ) => JSON.stringify( c[ k ] ) !== JSON.stringify( c4[ k ] ) );
		check( 'Импорт после удаления: сайт снова такой же — те же количества записей, терминов, меню, авторов, комментариев, настройки и «Чтение» (свои записи — сверх демо)',
			JSON.stringify( same ) === JSON.stringify( [ 'post', 'page' ] ) && c4.post[ 0 ] === c.post[ 0 ] && c4.post[ 1 ] === c.post[ 1 ] + 1 && c4.page[ 0 ] === c.page[ 0 ] && c4.page[ 1 ] === c.page[ 1 ] + 1,
			JSON.stringify( [ same, c4 ] ) );
		const restored = evalJson( `echo wp_json_encode( array( get_post( ${ own.vacancy } )->post_title, (int) count( get_posts( array( 'post_type' => 'vacancy', 'numberposts' => -1, 's' => '(изменено)' ) ) ) ) );` );
		check( 'Оставленная демо-вакансия не задублировалась; --force=<ключ> вернул ей текст из демо', ! restored[ 0 ].includes( '(изменено)' ) && 0 === restored[ 1 ], JSON.stringify( restored ) );
		const codes2 = await statuses( menuUrls() );
		check( 'После повторного импорта все страницы меню снова открываются', Object.values( codes2 ).every( ( s ) => 200 === s ) && Object.keys( codes2 ).length === urls.length, JSON.stringify( codes2 ) );
	} finally {
		if ( gone ) {
			wp( 'trust', 'demo', 'import', '--force' );
		}
		if ( mine.length ) {
			wp( 'eval', `foreach ( array( ${ mine.join( ',' ) } ) as $id ) { wp_delete_post( $id, true ); }` );
		}
	}
	checkLog();
	finish();
} )().catch( ( e ) => {
	console.error( e );
	process.exit( 1 );
} );
