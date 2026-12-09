/**
 * Тест шага 5.8 — страница кейса (single-case.php, макет portfolio-blog-404/keys.html).
 *
 * Запуск: node wp-theme/tests/case.js
 *
 * Демо — кейс «Ремонт квартир». Проверяет первый экран (крошки, плашки отрасли и услуг, H1,
 * вводный текст, 4 результата — та же разметка и стили, что у «Первого экрана раздела»),
 * скриншот в рамке браузера (адрес сайта, alt, подпись, открытие на весь экран мышью и Enter,
 * Esc), карточку «О проекте» (строки, сроки по-русски, команда — тот же состав, что в разделе
 * «Кто работал над проектом», ссылка на него, «Хочу так же» → «Обсудим ваш проект», сайт клиента
 * в новой вкладке), раскладку (справа от разделов, едет под шапкой; уже 1024 px — над разделами),
 * «Похожие кейсы» (общие услуги, затем новые; карточки — те же, что в портфолио; на планшете две),
 * Article в микроразметке, тексты из настроек, крайние случаи (без сайта, без окончания, без
 * результатов, без команды, без услуг, кейс под паролем, свой состав и якорь команды), ширины
 * 1440–280, совпадение с макетом на 1280 / 768 / 390 px, axe-core, консоль и журнал WordPress.
 */

const path = require( 'path' );
const { launch, URL, OUT, check, finish, clearLog, checkLog, collectConsoleErrors, mockupUrl, comparePng, settle, isolate, wp, getSettings, setSettings } = require( './lib' );

const CASE = `${ URL }/portfolio/novyy-sayt-i-seo-dlya-kompanii-po-remontu-kvartir/`;
const MOCK = 'portfolio-blog-404/keys.html';
const MARK = 'ТестШаблонКейса';
const SETTINGS = [ 'tpl_case_about', 'tpl_case_team', 'tpl_case_cta', 'tpl_case_cta_url', 'tpl_case_similar' ];

const evalJson = ( php ) => JSON.parse( wp( 'eval', php ) );
const block = ( name, fields ) => `Trust\\Blocks::serialize( '${ name }', ${ fields } )`;

/** Опубликованный тестовый кейс: [ID]. */
function makeCase( title, extra = '', content = "''" ) {
	return Number( wp( 'eval', `$id = wp_insert_post( wp_slash( array( 'post_type' => 'case', 'post_status' => 'publish', 'post_title' => '${ MARK } ${ title }', 'post_content' => ${ content } ) ) ); ${ extra } echo $id;` ) );
}

/** Состояние страницы кейса. */
function state( page ) {
	return page.evaluate( () => {
		const text = ( el ) => ( el ? el.textContent.replace( /\s+/g, ' ' ).trim() : null );
		const path = ( a ) => ( a ? new URL( a.href, location.href ).pathname + new URL( a.href, location.href ).hash : null );
		const card = document.querySelector( '.case-card' );
		const shot = document.querySelector( '.case-shot__frame' );
		return {
			crumbs: [ ...document.querySelectorAll( '.hero-crumbs li' ) ].map( text ).filter( ( t ) => '/' !== t ),
			pills: [ ...document.querySelectorAll( '.hero-pills .hero-pill' ) ].map( ( p ) => ( p.classList.contains( 'hero-pill--accent' ) ? '*' : '' ) + text( p ) ),
			h1: [ ...document.querySelectorAll( 'h1' ) ].map( text ),
			lead: text( document.querySelector( '.hero-head .hero-lead' ) ),
			stats: [ ...document.querySelectorAll( '.hero-stats .hero-stat' ) ].map( ( s ) => text( s.querySelector( 'dd' ) ) + ' / ' + text( s.querySelector( 'dt' ) ) ),
			shot: shot ? {
				address: text( shot.querySelector( '.case-shot__address' ) ),
				alt: shot.querySelector( 'img' ).alt,
				caption: text( document.querySelector( '.case-shot__caption' ) ),
				href: shot.getAttribute( 'href' ).split( '/' ).pop(),
				label: shot.getAttribute( 'aria-label' ),
				badge: !! shot.querySelector( '.zoom-badge svg' ),
			} : null,
			facts: card ? [ ...card.querySelectorAll( '.case-card__fact' ) ].map( ( f ) => text( f.querySelector( 'dt' ) ) + ': ' + text( f.querySelector( 'dd' ) ) ) : null,
			label: [ text( card && card.querySelector( '.case-card__label' ) ), document.querySelector( '.case-aside' )?.getAttribute( 'aria-label' ) ],
			faces: card ? card.querySelectorAll( '.case-card__face' ).length : 0,
			team: card && card.querySelector( '.case-card__team-link' ) ? [ text( card.querySelector( '.case-card__team-link' ) ), card.querySelector( '.case-card__team-link' ).getAttribute( 'href' ) ] : null,
			cta: card ? [ text( card.querySelector( '.case-card__cta' ) ), card.querySelector( '.case-card__cta' ).getAttribute( 'href' ) ] : null,
			site: card && card.querySelector( '.case-card__site' ) ? [ text( card.querySelector( '.case-card__site' ) ), card.querySelector( '.case-card__site' ).getAttribute( 'href' ), card.querySelector( '.case-card__site' ).target, card.querySelector( '.case-card__site' ).rel ] : null,
			sections: [ ...document.querySelectorAll( '.case-main > .b-case' ) ].map( ( s ) => s.className.split( ' ' )[ 1 ] ),
			teamSection: document.querySelector( '.b-case-team' ) ? [ document.querySelector( '.b-case-team' ).id, document.querySelectorAll( '.b-case-team__card' ).length ] : null,
			similar: document.querySelector( '.case-similar' ) ? {
				title: text( document.querySelector( '#similar-title' ) ),
				all: [ text( document.querySelector( '.case-similar .more-grid__all' ) ), path( document.querySelector( '.case-similar .more-grid__all' ) ) ],
				cards: [ ...document.querySelectorAll( '.case-similar .b-cases__card' ) ].map( ( a ) => path( a ) ),
				titles: [ ...document.querySelectorAll( '.case-similar .b-cases__card h3' ) ].map( text ),
			} : null,
			ctaBlock: document.querySelector( '.b-cta' ) ? [ document.querySelector( '.b-cta' ).id, document.querySelector( '.b-cta' ).classList.contains( 'trust-bg-white' ), text( document.querySelector( '.b-cta h2' ) ) ] : null,
			graph: [ ...document.querySelectorAll( 'script[type="application/ld+json"]' ) ].flatMap( ( x ) => JSON.parse( x.textContent )[ '@graph' ] || [] ),
		};
	} );
}

/**
 * Сравнение снимков темы и макета.
 *
 * @param {import('playwright').Page} page Страница.
 * @param {Object}                    o    name, width, theme, mock, before(page), mockBefore(page).
 */
async function compare( page, o ) {
	const base = path.join( OUT, `case-page-${ o.name }-${ o.width }` );
	await page.setViewportSize( { width: o.width, height: 900 } );
	await page.goto( CASE, { waitUntil: 'networkidle' } );
	await settle( page );
	await page.mouse.move( 0, 0 );
	await o.before( page );
	await isolate( page, o.theme );
	await page.waitForTimeout( 200 );
	await page.locator( o.theme ).first().screenshot( { path: `${ base }-theme.png` } );
	await page.goto( mockupUrl( MOCK ), { waitUntil: 'networkidle' } );
	await settle( page );
	await page.mouse.move( 0, 0 );
	await o.mockBefore( page );
	await isolate( page, o.mock );
	await page.waitForTimeout( 200 );
	await page.locator( o.mock ).first().screenshot( { path: `${ base }-mockup.png` } );
	const diff = comparePng( `${ base }-mockup.png`, `${ base }-theme.png`, `${ base }-diff.png` );
	check( `Макет ${ MOCK }, ${ o.name }, ${ o.width }px: совпадение (≤ 2 %)`, diff <= 2, `${ diff.toFixed( 2 ) } %` );
}

( async () => {
	clearLog();
	const browser = await launch();
	const page = await browser.newPage( { viewport: { width: 1280, height: 900 } } );
	const errors = collectConsoleErrors( page );
	const saved = getSettings( SETTINGS );
	const temp = [];
	try {
		wp( 'eval', `foreach ( get_posts( array( 'post_type' => 'case', 'post_status' => 'any', 'numberposts' => -1, 's' => '${ MARK }' ) ) as $p ) { wp_delete_post( $p->ID, true ); }` );
		const expect = evalJson( `
			$c    = get_page_by_path( 'novyy-sayt-i-seo-dlya-kompanii-po-remontu-kvartir', OBJECT, 'case' );
			$path = static fn( $p ) => wp_parse_url( get_permalink( $p ), PHP_URL_PATH );
			$case = static fn( $t ) => get_posts( array( 'post_type' => 'case', 'title' => $t, 'numberposts' => 1 ) )[0];
			echo wp_json_encode( array(
				'id'        => $c->ID,
				'portfolio' => wp_parse_url( Trust\\Page_Types::url( 'portfolio' ), PHP_URL_PATH ),
				'factory'   => $path( $case( 'Каталог продукции для завода металлоконструкций' ) ),
				'dental'    => $path( $case( 'Локальное SEO и карты для стоматологии' ) ),
				'shop'      => $path( $case( 'Интернет-магазин мебели с нуля и запуск рекламы' ) ),
				'team'      => array_values( array_map( 'get_the_title', array_keys( Trust\\Cases::members( $c->ID ) ) ) ),
			) );
		` );

		// ===== Демо: первый экран, скриншот, «О проекте», разделы, похожие кейсы =====
		await page.goto( CASE, { waitUntil: 'networkidle' } );
		const s = await state( page );
		check( 'Крошки «Главная / Портфолио / Ремонт квартир под ключ», один H1 — заголовок кейса',
			JSON.stringify( s.crumbs ) === JSON.stringify( [ 'Главная', 'Портфолио', 'Ремонт квартир под ключ' ] ) && 1 === s.h1.length && 'Новый сайт и SEO для компании по ремонту квартир' === s.h1[ 0 ],
			JSON.stringify( [ s.crumbs, s.h1 ] ) );
		check( 'Плашки: отрасль (фиолетовая), затем услуги; вводный текст — поле «Вводный текст»',
			JSON.stringify( s.pills ) === JSON.stringify( [ '*Ремонт и строительство', 'SEO', 'Сайты' ] ) && /^\[Ремонт&Дизайн\] делает ремонт квартир под ключ/.test( s.lead ),
			JSON.stringify( [ s.pills, s.lead ] ) );
		check( 'Результаты: 4 цифры, значение над подписью',
			JSON.stringify( s.stats ) === JSON.stringify( [ '+[N]% / визитов из поиска', '[N] из [N] / запросов в топ-10', '×[N] / заявок с сайта', '[N] мес. / срок работ' ] ),
			JSON.stringify( s.stats ) );
		const heroShared = await page.evaluate( () => {
			const box = document.querySelector( '.case-hero .hero-box' );
			const dd = document.querySelector( '.hero-stat dd' );
			const dt = document.querySelector( '.hero-stat dt' );
			return [ getComputedStyle( box ).backgroundColor, getComputedStyle( box ).borderTopLeftRadius, dd.getBoundingClientRect().top < dt.getBoundingClientRect().top, [ ...document.styleSheets ].some( ( sh ) => /assets\/css\/hero\.css/.test( sh.href || '' ) ) ];
		} );
		check( 'Первый экран — общая тёмная карточка (hero.css): индиго, скругление 28 px, цифры как у «Первого экрана раздела»',
			'rgb(30, 27, 75)' === heroShared[ 0 ] && '28px' === heroShared[ 1 ] && heroShared[ 2 ] && heroShared[ 3 ], JSON.stringify( heroShared ) );
		check( 'Скриншот в рамке браузера: адрес — домен сайта клиента, alt и подпись — из медиатеки, значок «развернуть», ссылка на оригинал',
			s.shot && 'example.com' === s.shot.address && 'Главная страница сайта компании по ремонту квартир' === s.shot.alt && 'Главный экран нового сайта. [Скриншот сайта клиента]' === s.shot.caption && /^project-repair(-\d+)?\.webp$/.test( s.shot.href ) && s.shot.badge && /^Открыть на весь экран: Главная страница/.test( s.shot.label ),
			JSON.stringify( s.shot ) );
		check( 'Карточка «О проекте»: клиент, отрасль (чем занимается клиент), регион, сроки по-русски, услуги',
			JSON.stringify( s.facts ) === JSON.stringify( [ 'Клиент: [Ремонт&Дизайн]', 'Отрасль: Ремонт квартир', 'Регион: [Город]', 'Сроки: январь 2026 — июнь 2026', 'Услуги: SEO, Сайты' ] ) && 'О проекте' === s.label[ 0 ] && 'О проекте' === s.label[ 1 ],
			JSON.stringify( [ s.facts, s.label ] ) );
		check( 'Команда в карточке — тот же состав, что в разделе «Кто работал над проектом»: 3 фото, «Команда проекта — 3 человека» → #case-team',
			3 === s.faces && s.team && 'Команда проекта — 3 человека' === s.team[ 0 ] && '#case-team' === s.team[ 1 ] && s.teamSection && 'case-team' === s.teamSection[ 0 ] && 3 === s.teamSection[ 1 ] && 3 === expect.team.length,
			JSON.stringify( [ s.faces, s.team, s.teamSection, expect.team ] ) );
		check( '«Хочу так же» → «Обсудим ваш проект» внизу (якорь contacts, белый фон); «Открыть сайт клиента» — в новой вкладке, rel=noopener',
			s.cta && 'Хочу так же' === s.cta[ 0 ] && '#contacts' === s.cta[ 1 ] && s.ctaBlock && 'contacts' === s.ctaBlock[ 0 ] && s.ctaBlock[ 1 ] && 'Обсудим ваш проект' === s.ctaBlock[ 2 ] && s.site && /^Открыть сайт клиента/.test( s.site[ 0 ] ) && 'https://example.com/' === s.site[ 1 ] && '_blank' === s.site[ 2 ] && 'noopener' === s.site[ 3 ],
			JSON.stringify( [ s.cta, s.ctaBlock, s.site ] ) );
		check( 'Разделы кейса по порядку в колонке слева (с «Динамикой ключевых слов» после «Результата»)',
			JSON.stringify( s.sections ) === JSON.stringify( [ 'b-case-task', 'b-case-obstacles', 'b-case-work', 'b-case-results', 'b-case-positions', 'b-case-quote', 'b-case-team' ] ), JSON.stringify( s.sections ) );
		check( '«Похожие кейсы»: сначала с большим числом общих услуг (завод: SEO и сайты), затем новые с одной общей; «Все кейсы» → портфолио',
			s.similar && 'Похожие кейсы' === s.similar.title && JSON.stringify( s.similar.cards ) === JSON.stringify( [ expect.factory, expect.dental, expect.shop ] ) && 'Все кейсы' === s.similar.all[ 0 ] && expect.portfolio === s.similar.all[ 1 ] && ! s.similar.cards.includes( new globalThis.URL( CASE ).pathname ),
			JSON.stringify( [ s.similar, expect ] ) );

		// Карточки — те же, что в портфолио (один источник: Trust\Cases_Grid::card()).
		const cardHtml = ( p, href ) => p.evaluate( ( h ) => {
			const a = [ ...document.querySelectorAll( 'a.b-cases__card' ) ].find( ( x ) => new URL( x.href ).pathname === h );
			if ( ! a ) {
				return null;
			}
			const box = a.getBoundingClientRect();
			// decoding / loading / fetchpriority WordPress ставит сам по месту картинки на странице.
			return [ a.outerHTML.replace( /\s(srcset|sizes|decoding|loading|fetchpriority)="[^"]*"/g, '' ), getComputedStyle( a ).borderTopLeftRadius, getComputedStyle( a.querySelector( '.b-cases__title' ) ).fontSize, Math.round( box.width ) > 0 ];
		}, href );
		const onCase = await cardHtml( page, expect.dental );
		await page.goto( `${ URL }${ expect.portfolio }`, { waitUntil: 'networkidle' } );
		const onPortfolio = await cardHtml( page, expect.dental );
		check( 'Карточка похожего кейса — та же разметка и стили, что в портфолио',
			onCase && onPortfolio && JSON.stringify( onCase ) === JSON.stringify( onPortfolio ), JSON.stringify( [ onCase && onCase.slice( 1 ), onPortfolio && onPortfolio.slice( 1 ) ] ) );

		// Микроразметка
		const article = s.graph.find( ( n ) => 'Article' === n[ '@type' ] );
		check( 'Article: заголовок, описание, скриншот, даты, автор и издатель — организация, about — услуги',
			article && 'Новый сайт и SEO для компании по ремонту квартир' === article.headline && article.description && /project-repair/.test( article.image?.url || '' ) && article.datePublished && article.dateModified && /#organization$/.test( article.author?.[ '@id' ] || '' ) && /#organization$/.test( article.publisher?.[ '@id' ] || '' ) && JSON.stringify( ( article.about || [] ).map( ( a ) => a.name ) ) === JSON.stringify( [ 'SEO', 'Сайты' ] ) && 1 === s.graph.filter( ( n ) => 'Article' === n[ '@type' ] ).length,
			JSON.stringify( article ) );

		// ===== Просмотр скриншота на весь экран =====
		await page.goto( CASE, { waitUntil: 'networkidle' } );
		const zoom = [];
		for ( const key of [ false, true ] ) {
			if ( key ) {
				await page.focus( '.case-shot__frame' );
				await page.keyboard.press( 'Enter' );
			} else {
				await page.click( '.case-shot__frame' );
			}
			await page.waitForTimeout( 250 );
			zoom.push( await page.evaluate( () => {
				const d = document.querySelector( 'dialog.lightbox' );
				return [ !! ( d && d.open ), d ? d.querySelector( '.lightbox__img' ).getAttribute( 'src' ).split( '/' ).pop() : '', d ? d.querySelector( '.lightbox__caption' ).textContent.trim() : '' ];
			} ) );
			await page.keyboard.press( 'Escape' );
			await page.waitForTimeout( 200 );
			zoom[ zoom.length - 1 ].push( await page.evaluate( () => ! document.querySelector( 'dialog.lightbox' ).open ), await page.evaluate( () => document.activeElement.classList.contains( 'case-shot__frame' ) ) );
		}
		check( 'Скриншот открывается на весь экран (мышью и Enter) с подписью, Esc закрывает, фокус возвращается',
			zoom.every( ( z ) => z[ 0 ] && /^project-repair\.webp$/.test( z[ 1 ] ) && 'Главный экран нового сайта. [Скриншот сайта клиента]' === z[ 2 ] && z[ 3 ] && z[ 4 ] ),
			JSON.stringify( zoom ) );

		// ===== Раскладка =====
		const layout = {};
		for ( const width of [ 1280, 768, 390 ] ) {
			await page.setViewportSize( { width, height: 900 } );
			await page.goto( CASE, { waitUntil: 'networkidle' } );
			layout[ width ] = await page.evaluate( () => {
				const r = ( sel ) => document.querySelector( sel ).getBoundingClientRect();
				const items = [ ...document.querySelectorAll( '.case-similar .b-cases__item' ) ];
				return {
					aside: Math.round( r( '.case-aside' ).width ),
					main: Math.round( r( '.case-main' ).width ),
					asideRight: r( '.case-aside' ).left > r( '.case-main' ).left,
					asideAbove: r( '.case-aside' ).bottom <= r( '.case-main' ).top,
					sticky: getComputedStyle( document.querySelector( '.case-aside' ) ).position,
					stats: new Set( [ ...document.querySelectorAll( '.hero-stat' ) ].map( ( x ) => Math.round( x.getBoundingClientRect().top ) ) ).size,
					similar: items.filter( ( li ) => 'none' !== getComputedStyle( li ).display ).length,
					similarRows: new Set( items.filter( ( li ) => 'none' !== getComputedStyle( li ).display ).map( ( li ) => Math.round( li.getBoundingClientRect().top ) ) ).size,
					heroFull: Math.round( r( '.case-hero .hero-box' ).width ) === document.documentElement.clientWidth,
					address: 'none' !== getComputedStyle( document.querySelector( '.case-shot__address' ) ).display,
					// «Все кейсы»: высота, ширина как у секции, место (справа от заголовка или под карточками)
					all: ( () => {
						const a = r( '.case-similar .more-grid__all' );
						const h = r( '#similar-title' );
						const list = r( '.case-similar .more-grid__list' );
						return [ Math.round( a.height ), Math.round( a.width ) === Math.round( list.width ), a.top >= list.bottom, a.left > h.right ];
					} )(),
					// Крошки — одна строка (правка заказчика: общее правило для всех крошек); строка — по середине пунктов
					crumbs: new Set( [ ...document.querySelectorAll( '.breadcrumbs__item' ) ].map( ( li ) => Math.round( ( li.getBoundingClientRect().top + li.getBoundingClientRect().bottom ) / 2 ) ) ).size,
				};
			} );
		}
		check( '1280: разделы слева (788 px), «О проекте» справа (340 px) и едет со страницей; 4 цифры в строку; три похожих кейса в ряд',
			340 === layout[ 1280 ].aside && 788 === layout[ 1280 ].main && layout[ 1280 ].asideRight && 'sticky' === layout[ 1280 ].sticky && 1 === layout[ 1280 ].stats && 3 === layout[ 1280 ].similar && 1 === layout[ 1280 ].similarRows && JSON.stringify( layout[ 1280 ].all ) === JSON.stringify( [ 40, false, false, true ] ),
			JSON.stringify( layout[ 1280 ] ) );
		check( '768: «О проекте» над разделами во всю ширину, не закреплена; цифры по две; похожих кейсов два в ряд',
			layout[ 768 ].asideAbove && layout[ 768 ].aside === layout[ 768 ].main && 'static' === layout[ 768 ].sticky && 2 === layout[ 768 ].stats && 2 === layout[ 768 ].similar && 1 === layout[ 768 ].similarRows && JSON.stringify( layout[ 768 ].all ) === JSON.stringify( [ 40, false, false, true ] ),
			JSON.stringify( layout[ 768 ] ) );
		check( '390: первый экран во всю ширину, цифры в столбик, без адреса в рамке, три похожих кейса в столбик, «Все кейсы» (40 px) — под карточками во всю ширину',
			layout[ 390 ].asideAbove && layout[ 390 ].heroFull && 4 === layout[ 390 ].stats && ! layout[ 390 ].address && 3 === layout[ 390 ].similar && 3 === layout[ 390 ].similarRows && JSON.stringify( layout[ 390 ].all ) === JSON.stringify( [ 40, true, true, false ] ),
			JSON.stringify( layout[ 390 ] ) );

		check( 'Крошки в одну строку на 1280, 768 и 390 (общее правило крошек)', [ 1280, 768, 390 ].every( ( w ) => 1 === layout[ w ].crumbs ), JSON.stringify( [ 1280, 768, 390 ].map( ( w ) => layout[ w ].crumbs ) ) );
		await page.setViewportSize( { width: 390, height: 900 } );
		await page.goto( `${ URL }/portfolio/internet-magazin-mebeli-s-nulya-i-zapusk-reklamy/`, { waitUntil: 'networkidle' } );
		const longCrumbs = await page.evaluate( () => {
			const list = document.querySelector( '.breadcrumbs__list' );
			const items = [ ...list.querySelectorAll( '.breadcrumbs__item' ) ];
			const box = list.getBoundingClientRect();
			return [ new Set( items.map( ( li ) => Math.round( ( li.getBoundingClientRect().top + li.getBoundingClientRect().bottom ) / 2 ) ) ).size, list.scrollWidth > list.clientWidth, list.scrollLeft, Math.round( box.left ), Math.round( box.right ), document.documentElement.scrollWidth <= innerWidth ];
		} );
		check( 'Длинные крошки кейса («Интернет-магазин мебели…») на 390: одна строка, прокручивается вбок до края экрана, сначала — начало',
			1 === longCrumbs[ 0 ] && longCrumbs[ 1 ] && 0 === longCrumbs[ 2 ] && 0 === longCrumbs[ 3 ] && 390 === longCrumbs[ 4 ] && longCrumbs[ 5 ], JSON.stringify( longCrumbs ) );

		// Колонка под шапкой (общее правило .sticky-side)
		await page.setViewportSize( { width: 1280, height: 900 } );
		await page.goto( CASE, { waitUntil: 'networkidle' } );
		const stick = async ( y ) => {
			await page.evaluate( ( to ) => window.scrollTo( 0, to ), y );
			await page.waitForTimeout( 700 );
			return page.evaluate( () => [ Math.round( document.querySelector( '.case-aside' ).getBoundingClientRect().top ), Math.round( document.querySelector( '.site-header' ).getBoundingClientRect().bottom ), document.querySelector( '.site-header' ).classList.contains( 'is-compact' ) ] );
		};
		await stick( 2200 );
		const down = await stick( 2600 );
		const up = await stick( 2400 );
		check( '«О проекте» под шапкой: прокрутка вниз — под полосой меню, вверх (шапка целиком) — опускается под шапку',
			down[ 2 ] && 24 === down[ 0 ] - down[ 1 ] && ! up[ 2 ] && 24 === up[ 0 ] - up[ 1 ], JSON.stringify( [ down, up ] ) );
		await page.evaluate( () => window.scrollTo( 0, 0 ) );
		await page.click( '.case-card__cta' );
		await page.waitForTimeout( 900 );
		const jumped = await page.evaluate( () => [ location.hash, Math.round( document.querySelector( '#contacts' ).getBoundingClientRect().top ) < window.innerHeight ] );
		check( '«Хочу так же» прокручивает к «Обсудим ваш проект»', '#contacts' === jumped[ 0 ] && jumped[ 1 ], JSON.stringify( jumped ) );

		// ===== Тексты из настроек =====
		setSettings( { tpl_case_about: 'Коротко о проекте', tpl_case_team: 'В команде {n}', tpl_case_cta: 'Обсудить проект', tpl_case_cta_url: '#case-team', tpl_case_similar: 'Ещё кейсы' } );
		await page.goto( CASE, { waitUntil: 'networkidle' } );
		const own = await state( page );
		setSettings( Object.fromEntries( SETTINGS.map( ( n ) => [ n, saved[ n ] || '' ] ) ) );
		check( 'Тексты «О проекте», команды, кнопки (и её ссылка) и «Похожие кейсы» — из «Настроек сайта → Тексты шаблонов»',
			'Коротко о проекте' === own.label[ 0 ] && 'Коротко о проекте' === own.label[ 1 ] && 'В команде 3 человека' === own.team[ 0 ] && 'Обсудить проект' === own.cta[ 0 ] && '#case-team' === own.cta[ 1 ] && 'Ещё кейсы' === own.similar.title,
			JSON.stringify( [ own.label, own.team, own.cta, own.similar && own.similar.title ] ) );

		// ===== Крайние случаи =====
		const member = wp( 'eval', 'echo get_posts( array( "post_type" => "team", "numberposts" => 1, "fields" => "ids", "orderby" => "ID", "order" => "ASC" ) )[0];' );
		const bare = makeCase( 'пустой', `update_post_meta( $id, 'trust_start', '20260315' ); wp_update_post( array( 'ID' => $id, 'post_excerpt' => 'Анонс из отрывка.' ) );` );
		temp.push( bare );
		const locked = makeCase( 'под паролем', "wp_set_object_terms( $id, array( 'seo' ), 'service_type' ); wp_update_post( array( 'ID' => $id, 'post_password' => 'secret', 'post_date' => gmdate( 'Y-m-d H:i:s', time() + 60 ) ) );" );
		temp.push( locked );
		await page.goto( `${ URL }/?p=${ bare }`, { waitUntil: 'networkidle' } );
		const b = await state( page );
		check( 'Без сайта, окончания, результатов, команды и услуг: нет адреса и «Открыть сайт клиента», «март 2026 — сейчас», нет цифр и строки команды; вводный текст — отрывок',
			b.shot === null && null === b.site && JSON.stringify( b.facts ) === JSON.stringify( [ 'Сроки: март 2026 — сейчас' ] ) && 0 === b.stats.length && null === b.team && 0 === b.pills.length && 'Анонс из отрывка.' === b.lead && b.cta && '#contacts' === b.cta[ 1 ],
			JSON.stringify( b ) );
		check( 'Без общих услуг «Похожие кейсы» — последние кейсы (3), без кейсов под паролем',
			b.similar && 3 === b.similar.cards.length && ! b.similar.titles.some( ( t ) => /под паролем/.test( t ) ), JSON.stringify( b.similar ) );
		await page.goto( CASE, { waitUntil: 'networkidle' } );
		const withLocked = await state( page );
		check( 'Кейс под паролем в «Похожих кейсах» не показывается', ! withLocked.similar.titles.some( ( t ) => /под паролем/.test( t ) ), JSON.stringify( withLocked.similar.titles ) );

		const teamCase = makeCase( 'своя команда', `update_post_meta( $id, 'trust_team', 0 );`, `${ block( 'case-task', "array( 'title' => 'Задача', 'text' => '<p>Текст.</p>' )" ) } . "\\n\\n" . ${ block( 'case-team', `array( 'anchor' => 'nasha-komanda', 'members' => array( array( 'member' => ${ Number( member ) }, 'role' => 'Роль' ) ) )` ) }` );
		temp.push( teamCase );
		await page.goto( `${ URL }/?p=${ teamCase }`, { waitUntil: 'networkidle' } );
		const t = await state( page );
		check( 'Свой состав и якорь блока «Кто работал над проектом» — и в карточке: «Команда проекта — 1 человек» → #nasha-komanda',
			t.team && 'Команда проекта — 1 человек' === t.team[ 0 ] && '#nasha-komanda' === t.team[ 1 ] && 1 === t.faces && t.teamSection && 'nasha-komanda' === t.teamSection[ 0 ],
			JSON.stringify( [ t.team, t.faces, t.teamSection ] ) );

		// ===== Сверка с макетом =====
		const hideFaces = ( p ) => p.addStyleTag( { content: '.case-card__faces, .case-card__faces + a, .dc-aside-card img { visibility: hidden !important; }' } );
		for ( const width of [ 1280, 768, 390 ] ) {
			await compare( page, {
				name: 'hero', width, theme: '.case-hero', mock: 'section.dc-hero-sec',
				before: async () => {},
				// Услуги — названия терминов (в макете — длинные названия)
				mockBefore: ( p ) => p.evaluate( () => {
					const pills = document.querySelectorAll( '.dc-hero-in > div:first-child > div:first-child > span' );
					pills[ 1 ].textContent = 'SEO';
					pills[ 2 ].textContent = 'Сайты';
				} ),
			} );
			await compare( page, {
				name: 'screenshot', width, theme: '.case-shot', mock: 'main > div:has(> figure)',
				before: ( p ) => p.evaluate( () => {
					const img = document.querySelector( '.case-shot__img' );
					img.removeAttribute( 'srcset' );
					img.src = img.src.replace( /-\d+x\d+(\.\w+)$/, '$1' );
					return img.decode().catch( () => {} );
				} ),
				// Адрес в рамке — домен из поля «Сайт клиента»
				mockBefore: ( p ) => p.evaluate( () => {
					document.querySelector( '.dc-browser-bar span:last-child' ).textContent = 'example.com';
				} ),
			} );
			await compare( page, {
				name: 'aside', width, theme: '.case-card', mock: '.dc-aside-card',
				before: hideFaces,
				// Сроки — по датам кейса, услуги — названия терминов
				mockBefore: async ( p ) => {
					await hideFaces( p );
					await p.evaluate( () => {
						const dd = document.querySelectorAll( '.dc-aside-card dd' );
						dd[ 3 ].textContent = 'январь 2026 — июнь 2026';
						dd[ 4 ].textContent = 'SEO, Сайты';
					} );
				},
			} );
		}

		// ===== Ширины, доступность, консоль =====
		const overflow = [];
		for ( const w of [ 1440, 1280, 1024, 768, 600, 390, 320, 280 ] ) {
			await page.setViewportSize( { width: w, height: 800 } );
			await page.goto( CASE, { waitUntil: 'networkidle' } );
			if ( await page.evaluate( () => document.documentElement.scrollWidth > window.innerWidth ) ) {
				overflow.push( w );
			}
		}
		check( 'Ширины 1440–280: без прокрутки вбок', 0 === overflow.length, overflow.join( ', ' ) );
		for ( const width of [ 1280, 390 ] ) {
			await page.setViewportSize( { width, height: 900 } );
			await page.goto( CASE, { waitUntil: 'networkidle' } );
			await page.addScriptTag( { path: require.resolve( 'axe-core' ) } );
			const axe = await page.evaluate( async () => ( await window.axe.run( document, { resultTypes: [ 'violations' ] } ) ).violations.filter( ( v ) => [ 'critical', 'serious' ].includes( v.impact ) ).map( ( v ) => `${ v.id }: ${ v.nodes.map( ( n ) => n.target.join( ' ' ) ).slice( 0, 3 ).join( ', ' ) }` ) );
			check( `axe, ${ width }px: нет нарушений critical/serious`, 0 === axe.length, axe.join( ' | ' ) );
		}
		check( 'Консоль браузера без ошибок', 0 === errors.length, errors.slice( 0, 3 ).join( ' | ' ) );
	} finally {
		if ( temp.length ) {
			wp( 'eval', `foreach ( array( ${ temp.join( ',' ) } ) as $id ) { wp_delete_post( $id, true ); }` );
		}
		setSettings( Object.fromEntries( SETTINGS.map( ( n ) => [ n, saved[ n ] || '' ] ) ) );
	}
	checkLog();
	await browser.close();
	finish();
} )().catch( ( e ) => {
	console.error( e );
	process.exit( 1 );
} );
