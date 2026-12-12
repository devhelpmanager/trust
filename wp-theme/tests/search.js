/**
 * Тест шага 5.9 — поиск по сайту (search.php, searchform.php; макета нет — из элементов сайта).
 *
 * Запуск: node wp-theme/tests/search.js
 *
 * Временные записи с редким словом: статья, ответ на вопрос, кейс и страница находятся;
 * сотрудник, вакансия, отзыв, черновик и статья под паролем — нет. Проверяет крошки, H1 с
 * запросом, «Найдено: N материалов», форму с запросом, карточки четырёх видов, пагинацию по 10
 * с якорем к результатам, «ничего не нашлось» и пустой запрос («Куда можно перейти»), title,
 * noindex, SearchResultsPage, тексты из «Тексты шаблонов → Поиск», экранирование запроса,
 * раскладку 1280 / 390, ширины 1440–280 (и длинный запрос), axe-core, консоль и журнал WordPress.
 */

const { launch, URL, check, finish, clearLog, checkLog, collectConsoleErrors, wp, getSettings, setSettings } = require( './lib' );

const WORD = 'квазиобзор';
const MANY = 'псевдолистание';
const SETTINGS = [ 'tpl_search_label', 'tpl_search_title', 'tpl_search_found', 'tpl_search_none', 'tpl_search_empty_title', 'tpl_search_empty', 'tpl_material_case', 'tpl_material_page' ];
const search = ( q, page = 1 ) => `${ URL }/${ page > 1 ? `page/${ page }/` : '' }?s=${ encodeURIComponent( q ) }`;

const evalJson = ( php ) => JSON.parse( wp( 'eval', php ) );

/** Состояние страницы поиска. */
function state( page ) {
	return page.evaluate( () => {
		const text = ( el ) => ( el ? el.textContent.replace( /\s+/g, ' ' ).trim() : null );
		const field = document.querySelector( '.nf-hero input[name="s"]' );
		const ld = [ ...document.querySelectorAll( 'script[type="application/ld+json"]' ) ].flatMap( ( x ) => JSON.parse( x.textContent )[ '@graph' ] || [] );
		return {
			title: document.title,
			robots: document.querySelector( 'meta[name="robots"]' ) ? document.querySelector( 'meta[name="robots"]' ).content : '',
			types: ld.map( ( n ) => n[ '@type' ] ),
			crumbs: [ ...document.querySelectorAll( 'nav.breadcrumbs li' ) ].map( text ).filter( ( t ) => '/' !== t ),
			badge: text( document.querySelector( '.nf-hero .hero-badge' ) ),
			h1: [ ...document.querySelectorAll( 'h1' ) ].map( text ),
			h1Html: document.querySelector( 'h1' ).children.length,
			lead: text( document.querySelector( '.nf-hero__lead' ) ),
			leadRole: document.querySelector( '.nf-hero__lead' ).getAttribute( 'role' ),
			value: field ? field.value : null,
			results: !! document.getElementById( 'results' ),
			resultsTitle: text( document.getElementById( 'nf-results-title' ) ),
			cards: [ ...document.querySelectorAll( '#results .material' ) ].map( ( a ) => ( {
				type: [ 'post', 'answer', 'case', 'page' ].find( ( t ) => a.classList.contains( `material--${ t }` ) ),
				href: new URL( a.href ).pathname,
				badge: text( a.querySelector( '.material__badge' ) ),
				rubric: text( a.querySelector( '.material__rubric' ) ),
				icon: !! a.querySelector( '.material__icon' ),
				cover: !! a.querySelector( '.material__cover' ),
				title: text( a.querySelector( 'h3' ) ),
				excerpt: text( a.querySelector( '.material__text' ) ),
				meta: text( a.querySelector( '.material__meta' ) ),
			} ) ),
			pager: document.querySelector( '#results .pager' ) ? [ document.querySelector( '#results .pager' ).getAttribute( 'aria-label' ), ...[ ...document.querySelectorAll( '#results .pager a' ) ].map( ( a ) => decodeURIComponent( new URL( a.href ).pathname + new URL( a.href ).search + new URL( a.href ).hash ) ) ] : null,
			links: [ ...document.querySelectorAll( '.nf-link__title' ) ].map( text ),
		};
	} );
}

( async () => {
	clearLog();
	const browser = await launch();
	const page = await browser.newPage( { viewport: { width: 1280, height: 900 } } );
	const errors = collectConsoleErrors( page );
	const saved = getSettings( SETTINGS );
	let temp = [];
	try {
		// ===== Временные записи =====
		const made = evalJson( `
			$industry = get_terms( array( 'taxonomy' => 'industry', 'hide_empty' => false, 'number' => 1 ) )[0];
			$add = function ( $type, $title, $extra = array() ) {
				return wp_insert_post( array_merge( array( 'post_type' => $type, 'post_status' => 'publish', 'post_title' => $title, 'post_content' => '<!-- wp:paragraph --><p>Текст.</p><!-- /wp:paragraph -->' ), $extra ) );
			};
			$ids = array(
				'post'     => $add( 'post', 'Статья: ${ WORD } для поиска', array( 'post_excerpt' => 'Анонс тестовой статьи.', 'post_date' => '2026-11-05 10:00:00' ) ),
				'question' => $add( 'question', 'Вопрос про ${ WORD }?', array( 'post_date' => '2026-11-04 10:00:00' ) ),
				'case'     => $add( 'case', 'Кейс: ${ WORD } в рознице', array( 'post_excerpt' => 'Анонс тестового кейса.', 'post_date' => '2026-11-03 10:00:00' ) ),
				'page'     => $add( 'page', 'Страница о ${ WORD }', array( 'post_date' => '2026-11-02 10:00:00' ) ),
				'team'     => $add( 'team', 'Сотрудник ${ WORD }' ),
				'vacancy'  => $add( 'vacancy', 'Вакансия ${ WORD }' ),
				'review'   => $add( 'review', 'Отзыв ${ WORD }' ),
				'draft'    => $add( 'post', 'Черновик ${ WORD }', array( 'post_status' => 'draft' ) ),
				'locked'   => $add( 'post', 'Закрытая ${ WORD }', array( 'post_password' => 'secret' ) ),
			);
			wp_set_object_terms( $ids['case'], array( $industry->term_id ), 'industry' );
			update_post_meta( $ids['page'], 'trust_seo_description', 'Описание тестовой страницы.' );
			$many = array();
			for ( $i = 1; $i <= 12; $i++ ) {
				$many[] = $add( 'post', 'Материал ${ MANY } ' . $i, array( 'post_date' => gmdate( 'Y-m-d H:i:s', strtotime( '2020-01-01' ) - $i * DAY_IN_SECONDS ) ) );
			}
			$path = function ( $id ) {
				return wp_parse_url( get_permalink( $id ), PHP_URL_PATH );
			};
			echo wp_json_encode( array( 'ids' => array_merge( array_values( $ids ), $many ), 'paths' => array_map( $path, $ids ), 'industry' => $industry->name ) );
		` );
		temp = made.ids;

		// ===== Найдено: 4 вида материалов =====
		await page.goto( search( WORD ), { waitUntil: 'networkidle' } );
		const s = await state( page );
		check( 'Крошки «Главная / Результаты поиска», плашка «Поиск», один H1 «Поиск: «запрос»», «Найдено: 4 материала» (role=status), в поле — запрос',
			JSON.stringify( s.crumbs ) === JSON.stringify( [ 'Главная', 'Результаты поиска' ] ) && 'Поиск' === s.badge && JSON.stringify( s.h1 ) === JSON.stringify( [ `Поиск: «${ WORD }»` ] ) &&
				'Найдено: 4 материала' === s.lead && 'status' === s.leadRole && WORD === s.value,
			JSON.stringify( [ s.crumbs, s.badge, s.h1, s.lead, s.value ] ) );
		check( 'Title «Поиск: «запрос» — [Бренд]», noindex, follow; микроразметка SearchResultsPage и крошки',
			`Поиск: «${ WORD }» — [Бренд]` === s.title && /noindex/.test( s.robots ) && ! /nofollow/.test( s.robots ) && s.types.includes( 'SearchResultsPage' ) && s.types.includes( 'BreadcrumbList' ),
			JSON.stringify( [ s.title, s.robots, s.types ] ) );
		check( 'Находятся статья, ответ на вопрос, кейс и страница (новые сверху); сотрудник, вакансия, отзыв, черновик и запись под паролем — нет; скрытый H2 «Результаты поиска»',
			JSON.stringify( s.cards.map( ( c ) => [ c.type, c.href ] ) ) === JSON.stringify( [ [ 'post', made.paths.post ], [ 'answer', made.paths.question ], [ 'case', made.paths.case ], [ 'page', made.paths.page ] ] ) && 'Результаты поиска' === s.resultsTitle && ! s.links.length,
			JSON.stringify( s.cards.map( ( c ) => [ c.type, c.title ] ) ) );
		const [ post, answer, kase, pg ] = s.cards;
		check( 'Карточки — общая карточка материала (как на странице тега): статья — обложка, «Статья», анонс; ответ — знак «?», «Ответ SEO-специалиста», дата ответа',
			post.cover && 'Статья' === post.badge && 'Анонс тестовой статьи.' === post.excerpt && answer.icon && ! answer.cover && 'Ответ SEO-специалиста' === answer.badge && /\d{4}/.test( answer.meta ),
			JSON.stringify( [ post, answer ] ) );
		check( 'Кейс — обложка, плашка «Кейс» и отрасль, анонс; страница — значок документа, плашка «Страница», описание из SEO',
			kase.cover && 'Кейс' === kase.badge && made.industry === kase.rubric && 'Анонс тестового кейса.' === kase.excerpt && pg.icon && ! pg.cover && 'Страница' === pg.badge && 'Описание тестовой страницы.' === pg.excerpt,
			JSON.stringify( [ kase, pg ] ) );

		// ===== Пагинация =====
		await page.goto( search( MANY ), { waitUntil: 'networkidle' } );
		const p1 = await state( page );
		await page.goto( search( MANY, 2 ), { waitUntil: 'networkidle' } );
		const p2 = await state( page );
		check( 'Пагинация: 10 результатов на странице, «Найдено: 12 материалов»; ссылки страниц сохраняют запрос и ведут к результатам (#results)',
			10 === p1.cards.length && 'Найдено: 12 материалов' === p1.lead && p1.pager && 'Страницы результатов поиска' === p1.pager[ 0 ] && p1.pager.includes( `/page/2/?s=${ MANY }#results` ) &&
				2 === p2.cards.length && p2.pager.includes( `/?s=${ MANY }#results` ),
			JSON.stringify( [ p1.cards.length, p1.lead, p1.pager, p2.cards.length, p2.pager ] ) );
		check( 'Страница 2: title с « - страница 2», в поле — тот же запрос', / - страница 2$/.test( p2.title ) && MANY === p2.value, JSON.stringify( [ p2.title, p2.value ] ) );

		// ===== Ничего не нашлось и пустой запрос =====
		await page.goto( search( 'zzzqqqxx' ), { waitUntil: 'networkidle' } );
		const none = await state( page );
		check( 'Ничего не нашлось: H1 с запросом, «По этому запросу ничего не нашлось…», без списка, ниже — «Куда можно перейти» (6 ссылок, как на 404)',
			'Поиск: «zzzqqqxx»' === none.h1[ 0 ] && /^По этому запросу ничего не нашлось\./.test( none.lead ) && ! none.results && 6 === none.links.length,
			JSON.stringify( [ none.h1, none.lead, none.results, none.links ] ) );
		await page.goto( `${ URL }/?s=+++`, { waitUntil: 'networkidle' } );
		const empty = await state( page );
		check( 'Пустой запрос (одни пробелы): H1 и title «Поиск по сайту», подсказка ввести запрос, ничего не ищется, «Куда можно перейти»',
			'Поиск по сайту' === empty.h1[ 0 ] && 'Поиск по сайту — [Бренд]' === empty.title && /^Введите, что вы ищете/.test( empty.lead ) && ! empty.results && 6 === empty.links.length && '' === empty.value,
			JSON.stringify( [ empty.h1, empty.title, empty.lead, empty.results, empty.value ] ) );

		// ===== Экранирование запроса =====
		const evil = '<b>x</b>"onmouseover="alert(1)';
		await page.goto( search( evil ), { waitUntil: 'networkidle' } );
		const esc = await state( page );
		check( 'Запрос с HTML и кавычками выводится текстом (в H1, title и поле), без разметки и атрибутов',
			`Поиск: «${ evil }»` === esc.h1[ 0 ] && 0 === esc.h1Html && evil === esc.value && esc.title.startsWith( 'Поиск: «<b>x</b>' ) && ! await page.evaluate( () => !! document.querySelector( '[onmouseover]' ) ),
			JSON.stringify( [ esc.h1, esc.value, esc.title ] ) );

		// ===== Поиск из формы на странице результатов =====
		await page.goto( search( WORD ), { waitUntil: 'networkidle' } );
		await page.fill( '.nf-hero input[name="s"]', MANY );
		await Promise.all( [ page.waitForURL( /\?s=/ ), page.press( '.nf-hero input[name="s"]', 'Enter' ) ] );
		const again = await state( page );
		check( 'Новый запрос из формы на странице результатов', `Поиск: «${ MANY }»` === again.h1[ 0 ] && 10 === again.cards.length, JSON.stringify( again.h1 ) );

		// ===== Тексты из настроек =====
		setSettings( {
			tpl_search_label: 'Искали', tpl_search_title: 'Результаты по «{query}»', tpl_search_found: 'Нашлось {n}', tpl_search_none: 'Пусто.',
			tpl_search_empty_title: 'Что ищем?', tpl_search_empty: 'Напишите запрос.', tpl_material_case: 'Проект', tpl_material_page: 'Раздел',
		} );
		await page.goto( search( WORD ), { waitUntil: 'networkidle' } );
		const t = await state( page );
		await page.goto( search( 'zzzqqqxx' ), { waitUntil: 'networkidle' } );
		const tn = await state( page );
		await page.goto( `${ URL }/?s=`, { waitUntil: 'networkidle' } );
		const te = await state( page );
		setSettings( Object.fromEntries( SETTINGS.map( ( n ) => [ n, saved[ n ] || '' ] ) ) );
		check( '«Тексты шаблонов → Поиск»: плашка, H1 ({query}), «Найдено» ({n}), «ничего не нашлось», пустой запрос, плашки кейса и страницы',
			'Искали' === t.badge && `Результаты по «${ WORD }»` === t.h1[ 0 ] && 'Нашлось 4 материала' === t.lead && 'Проект' === t.cards[ 2 ].badge && 'Раздел' === t.cards[ 3 ].badge &&
				'Пусто.' === tn.lead && 'Что ищем?' === te.h1[ 0 ] && 'Напишите запрос.' === te.lead,
			JSON.stringify( [ t.badge, t.h1, t.lead, t.cards.map( ( c ) => c.badge ), tn.lead, te.h1, te.lead ] ) );

		// ===== Раскладка =====
		const layout = {};
		for ( const width of [ 1280, 390 ] ) {
			await page.setViewportSize( { width, height: 900 } );
			await page.goto( search( WORD ), { waitUntil: 'networkidle' } );
			layout[ width ] = await page.evaluate( () => {
				const r = ( sel ) => document.querySelector( sel ).getBoundingClientRect();
				const field = r( '.nf-hero input' );
				const btn = r( '.nf-hero button' );
				const cover = r( '.material--case .material__cover' );
				const body = r( '.material--case .material__body' );
				return {
					list: Math.round( r( '#results .materials' ).width ),
					form: Math.abs( btn.top - field.top ) < 1 ? 'row' : ( btn.top >= field.bottom && Math.abs( btn.width - field.width ) < 1 ? 'column' : 'other' ),
					cover: cover.right <= body.left + 1 ? 'left' : ( cover.bottom <= body.top + 1 ? 'top' : 'other' ),
					page: getComputedStyle( document.querySelector( '.material--page .material__icon' ) ).display,
					overflow: document.documentElement.scrollWidth > innerWidth,
				};
			} );
		}
		check( 'Компьютер 1280: форма в строку, список карточек не шире 880 px, обложка кейса слева',
			'row' === layout[ 1280 ].form && 880 === layout[ 1280 ].list && 'left' === layout[ 1280 ].cover && 'none' !== layout[ 1280 ].page,
			JSON.stringify( layout[ 1280 ] ) );
		check( 'Телефон 390: поле и кнопка друг под другом, карточки во всю ширину, обложка кейса сверху; без прокрутки вбок',
			'column' === layout[ 390 ].form && 350 === layout[ 390 ].list && 'top' === layout[ 390 ].cover && ! layout[ 390 ].overflow,
			JSON.stringify( layout[ 390 ] ) );

		// ===== Ширины, длинный запрос, доступность, консоль =====
		const overflow = [];
		const long = 'оченьдлинныйзапросбезпробелов'.repeat( 4 );
		for ( const w of [ 1440, 1280, 1024, 768, 600, 390, 320, 280 ] ) {
			await page.setViewportSize( { width: w, height: 800 } );
			for ( const q of [ WORD, long ] ) {
				await page.goto( search( q ), { waitUntil: 'networkidle' } );
				if ( await page.evaluate( () => document.documentElement.scrollWidth > window.innerWidth ) ) {
					overflow.push( `${ w }${ q === long ? ' (длинный запрос)' : '' }` );
				}
			}
		}
		check( 'Ширины 1440–280: без прокрутки вбок, длинный запрос без пробелов переносится в H1', 0 === overflow.length, overflow.join( ', ' ) );
		for ( const width of [ 1280, 390 ] ) {
			for ( const q of [ WORD, 'zzzqqqxx' ] ) {
				await page.setViewportSize( { width, height: 900 } );
				await page.goto( search( q ), { waitUntil: 'networkidle' } );
				await page.addScriptTag( { path: require.resolve( 'axe-core' ) } );
				const axe = await page.evaluate( async () => ( await window.axe.run( document, { resultTypes: [ 'violations' ] } ) ).violations.filter( ( v ) => [ 'critical', 'serious' ].includes( v.impact ) ).map( ( v ) => `${ v.id }: ${ v.nodes.map( ( n ) => n.target.join( ' ' ) ).slice( 0, 3 ).join( ', ' ) }` ) );
				check( `axe, ${ width }px, ${ q === WORD ? 'результаты' : 'ничего не нашлось' }: нет нарушений critical/serious`, 0 === axe.length, axe.join( ' | ' ) );
			}
		}
		check( 'Консоль браузера без ошибок', 0 === errors.length, errors.slice( 0, 3 ).join( ' | ' ) );
	} finally {
		setSettings( Object.fromEntries( SETTINGS.map( ( n ) => [ n, saved[ n ] || '' ] ) ) );
		if ( temp.length ) {
			wp( 'eval', `foreach ( array( ${ temp.join( ',' ) } ) as $id ) { wp_delete_post( $id, true ); }` );
		}
	}
	checkLog();
	await browser.close();
	finish();
} )().catch( ( e ) => {
	console.error( e );
	process.exit( 1 );
} );
