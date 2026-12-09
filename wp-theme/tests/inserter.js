/**
 * Все блоки на всех страницах (шаг 8.1, этап 5).
 *
 * Группы в «плюсике» — один список Trust\Blocks::GROUPS: «Общие блоки» сверху, дальше по типам
 * страниц и записей, внутри группы — порядок страницы этого типа; каждый блок — ровно в одной
 * группе. Любой блок темы доступен на любой странице и в любой записи (статья, ответ, кейс),
 * кроме исключений: первые экраны, «Ответы SEO-специалистов» и «Кейсы» — только на страницах, по
 * одному. Тип страницы список блоков больше не меняет. «Динамика ключевых слов» вне кейса —
 * свои строки, регион и дата в настройках блока.
 *
 * Запуск: node wp-theme/tests/inserter.js (стенд — wp-theme/bin/local.sh start).
 *
 * @package Trust
 */

const { launch, URL, check, finish, clearLog, checkLog, collectConsoleErrors, login, wp } = require( './lib' );

const MARK = 'ТестПлюсик';
const json = ( code ) => JSON.parse( wp( 'eval', code ) );
const block = ( name, fields ) => `Trust\\Blocks::serialize( '${ name }', ${ fields } )`;

/** Создаёт запись (черновик или опубликованную) и возвращает id. */
function create( type, title, content, status = 'publish', template = '' ) {
	return Number( wp( 'eval', `
		$id = wp_insert_post( wp_slash( array( 'post_type' => '${ type }', 'post_status' => '${ status }', 'post_title' => '${ title }', 'post_content' => ${ content } ) ) );
		${ template ? `update_post_meta( $id, '_wp_page_template', '${ template }' );` : '' }
		echo $id;
	` ) );
}

/** Открывает запись в редакторе и ждёт настроек блоков. */
async function openEditor( page, id ) {
	await page.goto( `${ URL }/wp-admin/post.php?post=${ id }&action=edit` );
	await page.waitForFunction( () => window.wp && wp.data && wp.data.select( 'core/block-editor' ) && wp.data.select( 'core/block-editor' ).getBlocks().length && Array.isArray( wp.data.select( 'core/block-editor' ).getSettings().allowedBlockTypes ), null, { timeout: 60000 } );
	await page.waitForTimeout( 800 );
}

/**
 * Группы «плюсика» темы, как их показывает редактор: [ название, [ блоки ] ]. Редактор выводит
 * группы не сразу, а по одной — ждём, пока появятся все ожидаемые (count).
 */
async function inserterGroups( page, titles, count ) {
	await page.locator( '.editor-document-tools__inserter-toggle, .edit-post-header-toolbar__inserter-toggle' ).first().click();
	await page.waitForFunction( ( [ ours, n ] ) => [ ...document.querySelectorAll( '.block-editor-inserter__panel-header' ) ].filter( ( h ) => ours.includes( h.textContent.trim() ) ).length >= n, [ titles, count ], { timeout: 30000 } ).catch( () => {} );
	await page.waitForTimeout( 300 );
	const groups = await page.evaluate( ( ours ) => [ ...document.querySelectorAll( '.block-editor-inserter__panel-header' ) ]
		.map( ( head ) => [ head.textContent.trim(), [ ...( head.nextElementSibling ? head.nextElementSibling.querySelectorAll( '.block-editor-block-types-list__item-title' ) : [] ) ].map( ( t ) => t.textContent.trim() ) ] )
		.filter( ( g ) => ours.includes( g[ 0 ] ) ), titles );
	await page.keyboard.press( 'Escape' );
	return groups;
}

( async () => {
	clearLog();
	const browser = await launch();
	const created = [];
	try {
		// ===== Один список групп =====
		const reg = json( `
			$types = WP_Block_Type_Registry::get_instance();
			$groups = array();
			foreach ( Trust\\Blocks::GROUPS as $slug => $group ) {
				$groups[] = array( $slug, $group[0], array_map( static fn( $n ) => $types->get_registered( 'trust/' . $n )->title, $group[1] ) );
			}
			$names = Trust\\Blocks::names();
			$all   = array_merge( ...array_column( Trust\\Blocks::GROUPS, 1 ) );
			$wrong = array_filter( $names, static fn( $n ) => $types->get_registered( 'trust/' . $n )->category !== Trust\\Blocks::group( $n ) || '' === Trust\\Blocks::group( $n ) );
			$json  = array_filter( $names, static fn( $n ) => array_key_exists( 'category', (array) wp_json_file_decode( TRUST_DIR . '/blocks/' . $n . '/block.json', array( 'associative' => true ) ) ) );
			$cats  = array_slice( array_column( get_block_categories( new WP_Block_Editor_Context() ), 'slug' ), 0, count( Trust\\Blocks::GROUPS ) );
			echo wp_json_encode( array(
				'groups' => $groups,
				'count'  => count( $names ),
				'dup'    => array_keys( array_filter( array_count_values( $all ), static fn( $c ) => $c > 1 ) ),
				'wrong'  => array_values( $wrong ),
				'json'   => array_values( $json ),
				'cats'   => $cats,
				'order'  => $names === array_values( array_intersect( $all, $names ) ),
				'single' => array_map( static fn( $n ) => $types->get_registered( $n )->supports['multiple'] ?? true, array( 'trust/answers-list', 'trust/cases-grid', 'trust/hero-section', 'trust/hero-service' ) ),
			) );
		` );
		const titles = reg.groups.map( ( g ) => g[ 1 ] );
		check( 'Группы «плюсика» по порядку: «Общие блоки», Услуга, Портфолио, Кейс, Запись в блоге, Вопросы SEO, Ответ на вопрос, О компании, Команда, Отзывы, Карьера, Контакты, Документ',
			JSON.stringify( titles ) === JSON.stringify( [ 'Общие блоки', 'Услуга', 'Портфолио', 'Кейс', 'Запись в блоге', 'Вопросы SEO', 'Ответ на вопрос', 'О компании', 'Команда', 'Отзывы', 'Карьера', 'Контакты', 'Документ' ] ), JSON.stringify( titles ) );
		check( '«Общие блоки» — Обсудим ваш проект, Первый экран раздела, Блок с текстом, Картинка, Файл для скачивания, Видео, Оповещение, Вопрос-ответ, Отзывы клиентов, Статьи из блога',
			JSON.stringify( reg.groups[ 0 ][ 2 ] ) === JSON.stringify( [ 'Обсудим ваш проект', 'Первый экран раздела', 'Блок с текстом', 'Картинка', 'Файл для скачивания', 'Видео', 'Оповещение', 'Вопрос-ответ', 'Отзывы клиентов', 'Статьи из блога' ] ), JSON.stringify( reg.groups[ 0 ][ 2 ] ) );
		check( 'Каждый блок темы — ровно в одной группе; категория — из списка групп (в block.json её нет); блоки регистрируются в порядке групп',
			reg.count >= 69 && 0 === reg.dup.length && 0 === reg.wrong.length && 0 === reg.json.length && reg.order, JSON.stringify( [ reg.count, reg.dup, reg.wrong, reg.json, reg.order ] ) );
		check( 'Группы темы — первыми среди категорий редактора', JSON.stringify( reg.cats ) === JSON.stringify( reg.groups.map( ( g ) => g[ 0 ] ) ), JSON.stringify( reg.cats ) );
		check( 'По одному на странице: «Ответы SEO-специалистов», «Кейсы», первые экраны', reg.single.every( ( m ) => false === m ), JSON.stringify( reg.single ) );

		// ===== Разрешённые блоки по типам записей =====
		const allowed = json( `
			$theme = array_filter( array_keys( WP_Block_Type_Registry::get_instance()->get_all_registered() ), static fn( $n ) => str_starts_with( $n, 'trust/' ) );
			$out   = array();
			foreach ( array( 'page', 'post', 'question', 'case' ) as $type ) {
				$list = Trust\\Allowed_Blocks::for_post_type( $type );
				$out[ $type ] = array( 'missing' => array_values( array_diff( $theme, $list ) ), 'buttons' => in_array( 'core/buttons', $list, true ) );
			}
			echo wp_json_encode( $out );
		` );
		const pageOnly = allowed.post.missing.slice().sort();
		check( 'Страница: доступны все блоки темы и кнопки', 0 === allowed.page.missing.length && allowed.page.buttons, JSON.stringify( allowed.page ) );
		check( 'Статья, ответ, кейс: доступны все блоки темы, кроме 6 первых экранов, «Ответов SEO-специалистов» и «Кейсов»',
			8 === pageOnly.length && pageOnly.every( ( n ) => n.startsWith( 'trust/hero-' ) || [ 'trust/answers-list', 'trust/cases-grid' ].includes( n ) ) &&
			JSON.stringify( allowed.question.missing.slice().sort() ) === JSON.stringify( pageOnly ) && JSON.stringify( allowed.case.missing.slice().sort() ) === JSON.stringify( pageOnly ),
			JSON.stringify( [ allowed.post.missing, allowed.question.missing, allowed.case.missing ] ) );
		check( 'Блоки кейса, «Как бы поступил я», «Цитата с автором», блоки документа — и на страницах, и в записях',
			! allowed.post.missing.includes( 'trust/case-team' ) && ! allowed.page.missing.includes( 'trust/how-i-would' ) && ! allowed.page.missing.includes( 'trust/quote' ) && ! allowed.post.missing.includes( 'trust/summary' ) );

		// ===== Редактор =====
		const editor = await browser.newPage( { viewport: { width: 1400, height: 1000 } } );
		const errors = collectConsoleErrors( editor );
		await login( editor );

		const pageId = create( 'page', MARK + ' страница', "'<!-- wp:paragraph --><p>Текст.</p><!-- /wp:paragraph -->'", 'draft' );
		created.push( pageId );
		await openEditor( editor, pageId );
		const shown = await inserterGroups( editor, titles, titles.length );
		const expected = reg.groups.map( ( g ) => [ g[ 1 ], g[ 2 ] ] );
		check( 'Редактор страницы: в «плюсике» все группы темы по порядку, блоки в группе — в порядке списка',
			JSON.stringify( shown ) === JSON.stringify( expected ), JSON.stringify( shown.map( ( g ) => g[ 0 ] + ':' + g[ 1 ].length ) ) );

		// Тип страницы список блоков не меняет: на «Портфолио» есть «Ответы», «Коротко о главном» и блоки кейса.
		const folioId = create( 'page', MARK + ' портфолио', "'<!-- wp:paragraph --><p>Текст.</p><!-- /wp:paragraph -->'", 'draft', 'templates/portfolio.php' );
		created.push( folioId );
		await openEditor( editor, folioId );
		const folio = await editor.evaluate( () => {
			const list = wp.data.select( 'core/block-editor' ).getSettings().allowedBlockTypes;
			return [ 'trust/answers-list', 'trust/cases-grid', 'trust/summary', 'trust/case-positions', 'trust/how-i-would' ].map( ( n ) => list.includes( n ) );
		} );
		check( 'Тип страницы («Портфолио») блоки не скрывает: «Ответы SEO-специалистов», «Кейсы», «Коротко о главном», блоки кейса, «Как бы поступил я»', folio.every( Boolean ), JSON.stringify( folio ) );

		// Статья: первых экранов и «Ответов»/«Кейсов» нет — группы «Портфолио» и «Вопросы SEO» пустые и не видны.
		const postId = create( 'post', MARK + ' статья', `${ block( 'case-positions', 'array()' ) } . "\\n\\n<!-- wp:paragraph --><p>Текст.</p><!-- /wp:paragraph -->"`, 'draft' );
		created.push( postId );
		await openEditor( editor, postId );
		const postGroups = await inserterGroups( editor, titles, titles.length - 2 );
		const common = ( postGroups.find( ( g ) => 'Общие блоки' === g[ 0 ] ) || [ '', [] ] )[ 1 ];
		check( 'Редактор статьи: в «Общих блоках» нет «Первого экрана раздела»; групп «Портфолио» и «Вопросы SEO» нет; блоки кейса и документа есть',
			9 === common.length && ! common.includes( 'Первый экран раздела' ) && ! postGroups.some( ( g ) => [ 'Портфолио', 'Вопросы SEO' ].includes( g[ 0 ] ) ) &&
			postGroups.some( ( g ) => 'Кейс' === g[ 0 ] && 7 === g[ 1 ].length ) && postGroups.some( ( g ) => 'Документ' === g[ 0 ] && ! g[ 1 ].includes( 'Первый экран документа' ) ),
			JSON.stringify( postGroups.map( ( g ) => g[ 0 ] + ':' + g[ 1 ].length ) ) );
		const canvas = editor.frameLocator( 'iframe[name="editor-canvas"]' );
		await canvas.locator( '.b-case-positions' ).first().waitFor( { timeout: 60000 } );
		const warn = await canvas.locator( '.b-case-positions' ).first().textContent();
		check( 'Редактор статьи: пустая «Динамика ключевых слов» просит заполнить запросы в настройках блока (не «данные кейса»)', /добавьте их в настройках блока/.test( warn ) && ! /Данные кейса/.test( warn ), warn.trim().slice( 0, 160 ) );
		check( 'Редактор без ошибок JavaScript', 0 === errors.length, errors.slice( 0, 3 ).join( ' | ' ) );
		await editor.close();

		// ===== «Динамика ключевых слов» в статье: свои строки, регион и дата =====
		const rows = "array( 'rows' => array( array( 'query' => 'продвижение сайта', 'yandex' => 3, 'google' => 7 ), array( 'query' => 'seo аудит', 'yandex' => 12, 'google' => '' ) ), 'region' => 'Москва', 'date' => '2026-11-01' )";
		const liveId = create( 'post', MARK + ' динамика', `"<!-- wp:paragraph --><p>Текст до.</p><!-- /wp:paragraph -->\\n\\n" . ${ block( 'case-positions', rows ) } . "\\n\\n" . ${ block( 'case-positions', 'array()' ) }` );
		created.push( liveId );
		const site = await browser.newPage( { viewport: { width: 1280, height: 900 } } );
		const siteErrors = collectConsoleErrors( site );
		await site.goto( `${ URL }/?p=${ liveId }` );
		const live = await site.evaluate( () => {
			const s = [ ...document.querySelectorAll( '.b-case-positions' ) ];
			return {
				count: s.length,
				inText: s.every( ( el ) => el.classList.contains( 'is-in-text' ) ),
				rows: s[ 0 ] ? [ ...s[ 0 ].querySelectorAll( 'tbody tr' ) ].map( ( tr ) => [ ...tr.children ].map( ( c ) => c.textContent.trim() ).join( '|' ) ) : [],
				top: s[ 0 ] ? s[ 0 ].querySelectorAll( '.pos-badge.is-top' ).length : 0,
				note: s[ 0 ] && s[ 0 ].querySelector( '.case-note' ) ? s[ 0 ].querySelector( '.case-note' ).textContent.trim() : '',
				h2: s[ 0 ] ? s[ 0 ].querySelector( 'h2' ).textContent.trim() : '',
			};
		} );
		check( 'Статья: «Динамика ключевых слов» со своими строками — таблица запросов (позиция 1–3 — фиолетовая, нет позиции — «—»), регион и дата; пустой блок на сайте не выводится',
			1 === live.count && live.inText && 2 === live.rows.length && 'продвижение сайта|3|7' === live.rows[ 0 ] && /^seo аудит\|12\|—/.test( live.rows[ 1 ] ) && 1 === live.top && 'Москва · данные на 01.11.2026' === live.note && 'Динамика ключевых слов' === live.h2,
			JSON.stringify( live ) );
		check( 'Консоль браузера на сайте без ошибок', 0 === siteErrors.length, siteErrors.slice( 0, 3 ).join( ' | ' ) );
		await site.close();

		// В кейсе без своих строк — данные кейса (как раньше).
		const fromCase = json( "$case = get_page_by_path( 'novyy-sayt-i-seo-dlya-kompanii-po-remontu-kvartir', OBJECT, 'case' ); echo wp_json_encode( array( 'post' => $case ? $case->ID : 0 ) );" );
		check( 'Демо-кейс для проверки данных кейса найден', fromCase.post > 0 );
		const caseHtml = await ( await fetch( `${ URL }/?p=${ fromCase.post }` ) ).text();
		check( 'Кейс: «Динамика ключевых слов» без своих строк — запросы из данных кейса', /b-case-positions/.test( caseHtml ) && /<tbody><tr><th scope="row">/.test( caseHtml ) );
	} finally {
		created.forEach( ( id ) => wp( 'post', 'delete', String( id ), '--force' ) );
	}

	await browser.close();
	checkLog();
	finish();
} )().catch( ( e ) => {
	console.error( e );
	process.exit( 1 );
} );
