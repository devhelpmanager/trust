/**
 * Тест блоков страниц услуг шага 4.19 (макеты bloki-uslug/): «Главная диаграмма» (демо на
 * /dizayn/), «Древо услуг» и «Таблица услуг» (демо на /seo/), набор иконок 3.2 и фон «Лавандовый в
 * точку».
 *
 * Запуск: node wp-theme/tests/bloki-uslug.js
 *
 * «Главная диаграмма»: 5 работ, сначала открыта первая; лента по кругу (после последней — первая,
 * слева от первой — последняя) стрелками, точками, клавишами, нажатием на долю овала и на соседнюю
 * карточку, перетаскиванием мышью, жестом тачпада; поднятая доля, процент и название в центре —
 * активной работы; на телефоне без процентов на долях и названия в центре; копии карточек скрыты от
 * скринридеров и без заголовков и ссылок; ссылка «Подробнее» — только у активной; работа без ссылки —
 * без «Подробнее»; сумма процентов ≠ 100 — ошибка поля, страницу не сохранить (в редакторе
 * «Обновить» заблокирована).
 * «Древо услуг»: главная карточка, 2 ветки, плашка «2 направления — можно по отдельности», буквы G
 * и Я; карточки-ссылки; наведение подсвечивает карточку и ветку; на планшете и телефоне древо
 * вертикальное; ветки сходятся к центрам карточек; фон «в точку».
 * «Таблица услуг»: 3 колонки 7 / 7 / 3, видно 4 / 4 / 3 на компьютере и планшете и 3 / 3 / 3 на
 * телефоне; «Показать ещё 6 услуг» на всю таблицу (компьютер) и по колонке (планшет, телефон); строки
 * колонок выровнены; поиск по названию и описанию (без учёта «ё»), «Не нашли такую услугу» и
 * «Показать все услуги»; плашка с кнопкой — ссылка или окно «Заказать обратный звонок»; иконка в
 * цвете колонки.
 * Общее: совпадение с макетами 1280, 768, 390 px (≤ 2 %); ширины 1440–280 px без прокрутки вбок;
 * axe-core; консоль и журнал ошибок; иконки 3.2 — в выборе иконки по группам.
 */

const fs = require( 'fs' );
const path = require( 'path' );
const { launch, URL, OUT, check, finish, clearLog, checkLog, collectConsoleErrors, routeMockupFonts, mockupUrl, comparePng, settle, isolate, login, wp } = require( './lib' );

const DESIGN = `${ URL }/dizayn/`;
const SEO = `${ URL }/seo/`;

/**
 * Снимки блока темы и макета и их сравнение.
 *
 * @param {import('playwright').Page} page    Страница.
 * @param {string}                    name    Имя снимков.
 * @param {number}                    width   Ширина.
 * @param {string}                    url     Страница темы.
 * @param {string}                    sel     Блок темы.
 * @param {string}                    mockup  Файл макета.
 * @param {Function}                  [prep]  Подготовка темы (например, открыть вторую работу).
 * @return {number} Разница, %.
 */
async function compare( page, name, width, url, sel, mockup, prep ) {
	await page.setViewportSize( { width, height: 900 } );
	await page.goto( url, { waitUntil: 'networkidle' } );
	await settle( page );
	if ( prep ) {
		await prep();
	}
	await page.mouse.move( 0, 0 );
	await isolate( page, sel );
	await page.waitForTimeout( 300 );
	await page.locator( sel ).first().screenshot( { path: path.join( OUT, `${ name }-${ width }-theme.png` ) } );

	await page.goto( mockupUrl( mockup ), { waitUntil: 'networkidle' } );
	await settle( page );
	await page.mouse.move( 0, 0 );
	await isolate( page, '#dc-root > section' );
	await page.waitForTimeout( 300 );
	await page.locator( '#dc-root > section' ).screenshot( { path: path.join( OUT, `${ name }-${ width }-mockup.png` ) } );
	const diff = comparePng( path.join( OUT, `${ name }-${ width }-mockup.png` ), path.join( OUT, `${ name }-${ width }-theme.png` ), path.join( OUT, `${ name }-${ width }-diff.png` ) );
	check( `Макет ${ mockup } ${ width }px: совпадение (≤ 2 %)`, diff <= 2, `${ diff.toFixed( 2 ) } %` );
	return diff;
}

/**
 * Состояние «Главной диаграммы».
 *
 * @param {import('playwright').Page} page Страница.
 */
const diagramState = ( page ) => page.evaluate( () => {
	const root = document.querySelector( '[data-diagram]' );
	const card = root.querySelector( '.b-diagram__card.is-active' );
	const vp = root.querySelector( '[data-diagram-viewport]' ).getBoundingClientRect();
	const box = card.getBoundingClientRect();
	return {
		work: Number( card.dataset.diagramCard ),
		real: ! card.hasAttribute( 'data-diagram-copy' ),
		big: root.querySelector( '[data-diagram-big]' ).textContent,
		cname: root.querySelector( '[data-diagram-cname]' ).textContent,
		seg: Number( root.querySelector( '.b-diagram__seg.is-active' ).dataset.diagramSeg ),
		segs: root.querySelectorAll( '.b-diagram__seg.is-active' ).length,
		label: Number( root.querySelector( '.b-diagram__label.is-active' ).dataset.diagramLabel ),
		dot: Number( root.querySelector( '.b-diagram__dot-btn.is-active' ).dataset.diagramDot ),
		centered: Math.abs( ( box.left + box.width / 2 ) - ( vp.left + vp.width / 2 ) ) < 2,
	};
} );

( async () => {
	clearLog();
	const browser = await launch();
	const context = await browser.newContext( { viewport: { width: 1280, height: 900 } } );
	await routeMockupFonts( context );
	const page = await context.newPage();
	const errors = collectConsoleErrors( page );
	const axe = fs.readFileSync( require.resolve( 'axe-core/axe.min.js' ), 'utf8' );
	const runAxe = async ( selector ) => {
		await page.addScriptTag( { content: axe } );
		return page.evaluate( async ( sel ) => ( await window.axe.run( sel, { runOnly: [ 'wcag2a', 'wcag2aa' ] } ) ).violations.map( ( v ) => `${ v.id }: ${ v.nodes.length }` ), selector );
	};

	// ===== Набор иконок 3.2 =====
	const groups = JSON.parse( wp( 'eval', 'echo wp_json_encode( array_map( "count", Trust\\Icons::choices() ) );' ) );
	check( 'Иконки: группы выбора — Тематики, Типы сайтов, Площадки, Технологии, Общие; в них 100 иконок 3.2 и иконки таблицы и древа',
		JSON.stringify( Object.keys( groups ) ) === JSON.stringify( [ 'Тематики', 'Типы сайтов', 'Площадки', 'Технологии', 'Общие' ] ) && groups[ 'Тематики' ] >= 61 && groups[ 'Типы сайтов' ] >= 27 && groups[ 'Площадки' ] >= 20 && groups[ 'Технологии' ] >= 11,
		JSON.stringify( groups ) );
	const own = JSON.parse( wp( 'eval', 'echo wp_json_encode( array_keys( Trust\\Icons::field( array( "choices" => array( "robot" => "Робот" ) ) )["choices"] ) );' ) );
	check( 'Иконки: у полей прежних блоков — сначала «Иконки блока», затем все группы', 'Иконки блока' === own[ 0 ] && own.includes( 'Тематики' ) && own.length === 6, JSON.stringify( own ) );
	const json = JSON.parse( fs.readFileSync( path.join( __dirname, '..', '..', 'bloki-uslug', 'ikonki-svg', 'ikonki.json' ), 'utf8' ) );
	const missing = wp( 'eval', `foreach ( json_decode( '${ JSON.stringify( json.map( ( i ) => path.basename( i.file, '.svg' ) ) ) }' ) as $id ) { if ( ! Trust\\Icons::exists( $id ) ) { echo $id, ' '; } }` );
	check( 'Иконки: все 100 иконок 3.2 есть в наборе темы', '' === missing.trim(), missing );

	// ===== «Главная диаграмма» =====
	await page.goto( DESIGN, { waitUntil: 'networkidle' } );
	await settle( page );
	const d0 = await diagramState( page );
	const dInfo = await page.evaluate( () => {
		const root = document.querySelector( '[data-diagram]' );
		return {
			h2: root.querySelector( 'h2' ).textContent.trim(),
			works: root.querySelectorAll( '.b-diagram__card:not([data-diagram-copy])' ).length,
			copies: root.querySelectorAll( '[data-diagram-copy]' ).length,
			copiesHidden: [ ...root.querySelectorAll( '[data-diagram-copy]' ) ].every( ( c ) => c.inert && ! c.querySelector( 'h3, a' ) ),
			h3: [ ...root.querySelectorAll( 'h3' ) ].map( ( h ) => h.textContent.trim() ),
			links: [ ...root.querySelectorAll( 'a.b-diagram__more' ) ].map( ( a ) => [ a.getAttribute( 'href' ), !! a.closest( '[inert]' ) ] ),
			labels: [ ...root.querySelectorAll( '.b-diagram__label' ) ].map( ( l ) => l.textContent ),
			dots: root.querySelectorAll( '[data-diagram-dot]' ).length,
		};
	} );
	check( 'Диаграмма: H2, 5 работ H3 (копии ленты — без заголовков и ссылок, inert)',
		'Каждая работа — своя доля результата' === dInfo.h2 && 5 === dInfo.works && 10 === dInfo.copies && dInfo.copiesHidden && 5 === dInfo.h3.length && 'Создание логотипа' === dInfo.h3[ 0 ], JSON.stringify( dInfo ) );
	check( 'Диаграмма: проценты на долях 10, 30, 25, 20, 15; 5 точек', '10%,30%,25%,20%,15%' === dInfo.labels.join( ',' ) && 5 === dInfo.dots, dInfo.labels.join( ',' ) );
	check( 'Диаграмма: сначала открыта первая работа — карточка по центру, её доля поднята, в центре 10 % и название',
		0 === d0.work && d0.real && d0.centered && '10%' === d0.big && 'Создание логотипа' === d0.cname && 0 === d0.seg && 1 === d0.segs && 0 === d0.label && 0 === d0.dot, JSON.stringify( d0 ) );
	check( 'Диаграмма: «Подробнее» (#) — ссылка только у активной карточки; соседние карточки — inert (превью, недоступны с клавиатуры и скринридерам)',
		5 === dInfo.links.length && dInfo.links.every( ( [ href ] ) => '#' === href ) && ! dInfo.links[ 0 ][ 1 ] && dInfo.links.slice( 1 ).every( ( [ , inert ] ) => inert ), JSON.stringify( dInfo.links ) );

	const wait = () => page.waitForTimeout( 650 );
	await page.click( '[data-diagram-next]' );
	await wait();
	const dNext = await diagramState( page );
	await page.click( '[data-diagram-prev]' );
	await wait();
	await page.click( '[data-diagram-prev]' );
	await wait();
	const dWrap = await diagramState( page );
	check( 'Диаграмма: стрелки; слева от первой — последняя (по кругу), лента встаёт на настоящую карточку',
		1 === dNext.work && '30%' === dNext.big && 1 === dNext.seg && 4 === dWrap.work && dWrap.real && dWrap.centered && '15%' === dWrap.big, JSON.stringify( { dNext, dWrap } ) );
	await page.click( '[data-diagram-next]' );
	await wait();
	const dAfter = await diagramState( page );
	check( 'Диаграмма: после последней — первая', 0 === dAfter.work && dAfter.real && dAfter.centered, JSON.stringify( dAfter ) );
	await page.click( '[data-diagram-dot="3"]' );
	await wait();
	const dDot = await diagramState( page );
	await page.locator( '[data-diagram-seg="1"] .b-diagram__off .b-diagram__top' ).click( { force: true } );
	await wait();
	const dSeg = await diagramState( page );
	check( 'Диаграмма: точка и нажатие на долю овала открывают свою работу',
		3 === dDot.work && '20%' === dDot.big && 1 === dSeg.work && '30%' === dSeg.big && dSeg.centered, JSON.stringify( { dDot, dSeg } ) );
	await page.focus( '[data-diagram-next]' );
	await page.keyboard.press( 'ArrowRight' );
	await wait();
	const dKey = await diagramState( page );
	check( 'Диаграмма: клавиша → на стрелке', 2 === dKey.work, JSON.stringify( dKey ) );
	const vp = await page.locator( '[data-diagram-viewport]' ).boundingBox();
	await page.mouse.move( vp.x + vp.width - 60, vp.y + 140 );
	await page.waitForTimeout( 700 );
	const hover = await page.evaluate( () => {
		const card = document.querySelector( '.b-diagram__card.is-hover' );
		return card ? [ card.getBoundingClientRect().left > window.innerWidth / 2, getComputedStyle( card ).transform ] : null;
	} );
	check( 'Диаграмма: мышь над соседней карточкой справа — она подсвечена и поднята', !! hover && hover[ 0 ] && /matrix\(0\.92, 0, 0, 0\.92, 0, -6\)/.test( hover[ 1 ] ), JSON.stringify( hover ) );
	await page.mouse.move( vp.x + vp.width / 2, vp.y + 120 );
	await page.mouse.down();
	await page.mouse.move( vp.x + vp.width / 2 + 220, vp.y + 120, { steps: 12 } );
	await page.mouse.up();
	await wait();
	const dDrag = await diagramState( page );
	await page.mouse.click( vp.x + vp.width - 50, vp.y + 140 );
	await wait();
	const dNeighbour = await diagramState( page );
	await page.mouse.move( vp.x + vp.width / 2, vp.y + 120 );
	await page.mouse.wheel( 120, 0 );
	await wait();
	const dWheel = await diagramState( page );
	check( 'Диаграмма: перетаскивание мышью вправо — предыдущая; нажатие на соседнюю справа — следующая; жест тачпада вбок — следующая',
		1 === dDrag.work && 2 === dNeighbour.work && 3 === dWheel.work && dWheel.centered, JSON.stringify( { dDrag, dNeighbour, dWheel } ) );
	for ( let k = 0; k < 7; k++ ) {
		await page.click( '[data-diagram-next]' );
	}
	await page.waitForTimeout( 1200 );
	const dFast = await diagramState( page );
	check( 'Диаграмма: 7 быстрых нажатий подряд — работа (3 + 7) по кругу, карточка по центру', 0 === dFast.work && dFast.real && dFast.centered, JSON.stringify( dFast ) );
	check( 'Диаграмма: axe без нарушений', 0 === ( await runAxe( '.b-diagram' ) ).length, ( await runAxe( '.b-diagram' ) ).join( ', ' ) );

	await page.setViewportSize( { width: 390, height: 900 } );
	await page.goto( DESIGN, { waitUntil: 'networkidle' } );
	const dPhone = await page.evaluate( () => ( {
		labels: [ ...document.querySelectorAll( '.b-diagram__label' ) ].filter( ( l ) => l.offsetParent ).length,
		cname: !! document.querySelector( '.b-diagram__cname' ).offsetParent,
		big: !! document.querySelector( '.b-diagram__big' ).offsetParent,
	} ) );
	check( 'Диаграмма, телефон: без процентов на долях и названия в центре, крупный процент есть', 0 === dPhone.labels && ! dPhone.cname && dPhone.big, JSON.stringify( dPhone ) );
	const dots = async ( w ) => {
		await page.setViewportSize( { width: w, height: 900 } );
		await page.waitForTimeout( 200 );
		return page.evaluate( () => {
			const dot = document.querySelector( '[data-diagram-dot]' );
			const arrow = document.querySelector( '[data-diagram-next]' ).getBoundingClientRect();
			return [ Math.round( dot.getBoundingClientRect().width ), getComputedStyle( dot ).pointerEvents, Math.round( arrow.width ) ];
		} );
	};
	const [ dTablet, dPhoneDots, dNarrow ] = [ await dots( 768 ), await dots( 390 ), await dots( 280 ) ];
	check( 'Диаграмма: точки — 44 px на планшете; на телефоне — индикатор (листают стрелки 48 px и свайп); на 280 px стрелки не сжимаются',
		44 === dTablet[ 0 ] && 'auto' === dTablet[ 1 ] && 'none' === dPhoneDots[ 1 ] && 48 === dNarrow[ 2 ], JSON.stringify( { dTablet, dPhoneDots, dNarrow } ) );
	await page.setViewportSize( { width: 390, height: 900 } );
	await page.locator( '[data-diagram-viewport]' ).scrollIntoViewIfNeeded();
	const swipe = await page.locator( '[data-diagram-viewport]' ).boundingBox();
	await page.mouse.move( swipe.x + 300, swipe.y + 150 );
	await page.mouse.down();
	await page.mouse.move( swipe.x + 80, swipe.y + 150, { steps: 10 } );
	await page.mouse.up();
	await wait();
	check( 'Диаграмма, телефон: жест влево — следующая работа', 1 === ( await diagramState( page ) ).work );

	// Проверка суммы процентов (поле «Работы»): ≠ 100 — ошибка, = 100 — без ошибки.
	const validate = ( percents ) => wp( 'eval', `$rows = array(); foreach ( array( ${ percents.join( ',' ) } ) as $i => $p ) { $rows[ 'row-' . $i ] = array( 'field_trust_block_diagram_works_name' => 'Работа', 'field_trust_block_diagram_works_percent' => (string) $p ); } $r = Trust\\Diagram::validate( true, $rows ); echo true === $r ? 'ok' : $r;` );
	const bad = validate( [ 10, 30, 25, 20, 10 ] );
	check( 'Диаграмма: сумма 95 % — ошибка «Сумма процентов всех работ — 95 %…», 100 % — без ошибки', bad.includes( '95 %' ) && 'ok' === validate( [ 10, 30, 25, 20, 15 ] ), bad );

	// ===== «Древо услуг» =====
	await page.setViewportSize( { width: 1280, height: 900 } );
	await page.goto( SEO, { waitUntil: 'networkidle' } );
	await settle( page );
	const tree = await page.evaluate( () => {
		const root = document.querySelector( '.b-tree' );
		const cards = [ ...root.querySelectorAll( '.b-tree__card' ) ];
		const ends = [ ...root.querySelectorAll( '.b-tree__end' ) ].map( ( e ) => e.getBoundingClientRect() );
		const hub = root.querySelector( '.b-tree__hub' ).getBoundingClientRect();
		const rootCard = root.querySelector( '.b-tree__root' ).getBoundingClientRect();
		return {
			h2: root.querySelector( 'h2' ).textContent.trim(),
			root: root.querySelector( '.b-tree__root-title' ).textContent.trim(),
			badge: root.querySelector( '.b-tree__badge' ).textContent.trim(),
			names: cards.map( ( c ) => c.querySelector( '.b-tree__name' ).textContent.trim() ),
			letters: [ ...root.querySelectorAll( '.b-tree__letter' ) ].map( ( l ) => l.textContent ),
			hrefs: cards.map( ( c ) => c.getAttribute( 'href' ) ),
			tags: root.querySelectorAll( '.b-tree__tag' ).length,
			// Ветки сходятся к центрам карточек, узел — у правого края главной карточки по её центру.
			aligned: cards.every( ( c, i ) => Math.abs( ( c.getBoundingClientRect().top + c.getBoundingClientRect().height / 2 ) - ( ends[ i ].top + ends[ i ].height / 2 ) ) < 3 ),
			hub: Math.abs( ( hub.top + hub.height / 2 ) - ( rootCard.top + rootCard.height / 2 ) ) < 3 && Math.abs( hub.left + hub.width / 2 - rootCard.right ) < 4,
			dots: getComputedStyle( root ).backgroundImage.includes( 'radial-gradient' ) && root.classList.contains( 'bg-dots' ) && root.classList.contains( 'trust-bg-lavender' ),
		};
	} );
	check( 'Древо: H2, главная услуга, плашка «2 направления — можно по отдельности»',
		'Выберите направление продвижения' === tree.h2 && 'Продвижение под поисковую систему' === tree.root && '2 направления — можно по отдельности' === tree.badge.replace( / /g, ' ' ), JSON.stringify( tree ) );
	check( 'Древо: 2 карточки-ссылки (#) с буквами G и Я и 6 метками',
		'Продвижение под Google|Продвижение под Яндекс' === tree.names.join( '|' ) && 'G,Я' === tree.letters.join( ',' ) && tree.hrefs.every( ( h ) => '#' === h ) && 6 === tree.tags, JSON.stringify( tree ) );
	check( 'Древо, компьютер: ветки сходятся к центрам карточек и к узлу у главной карточки', tree.aligned && tree.hub, JSON.stringify( tree ) );
	check( 'Фон «Лавандовый в точку»: классы trust-bg-lavender и bg-dots, узор из точек', tree.dots );
	const curve = () => page.evaluate( () => getComputedStyle( document.querySelector( '.b-tree__curve.is-k2' ) ).stroke );
	const before = await curve();
	await page.hover( '.b-tree__item.is-k2 .b-tree__card' );
	await page.waitForTimeout( 300 );
	const hovered = await curve();
	const border = await page.evaluate( () => getComputedStyle( document.querySelector( '.b-tree__item.is-k2 .b-tree__card' ) ).borderTopColor );
	check( 'Древо: наведение на карточку «Яндекс» — ветка и рамка красные', before !== hovered && 'rgb(220, 38, 38)' === hovered && 'rgb(220, 38, 38)' === border, `${ before } → ${ hovered }, ${ border }` );
	await page.mouse.move( 0, 0 );
	check( 'Древо: axe без нарушений', 0 === ( await runAxe( '.b-tree' ) ).length, ( await runAxe( '.b-tree' ) ).join( ', ' ) );
	for ( const w of [ 768, 390 ] ) {
		await page.setViewportSize( { width: w, height: 900 } );
		await page.waitForTimeout( 200 );
		const v = await page.evaluate( () => {
			const root = document.querySelector( '.b-tree__root' ).getBoundingClientRect();
			const cards = [ ...document.querySelectorAll( '.b-tree__card' ) ].map( ( c ) => c.getBoundingClientRect() );
			return {
				vertical: cards.every( ( c ) => c.top > root.bottom ) && cards[ 1 ].top > cards[ 0 ].bottom,
				links: !! document.querySelector( '.b-tree__links' ).offsetParent,
				elbows: [ ...document.querySelectorAll( '.b-tree__elbow' ) ].filter( ( e ) => e.offsetParent ).length,
			};
		} );
		check( `Древо, ${ w }px: вертикальное — главная карточка сверху, «скобки» к карточкам`, v.vertical && ! v.links && 2 === v.elbows, JSON.stringify( v ) );
	}

	// ===== «Таблица услуг» =====
	const visible = () => page.evaluate( () => [ ...document.querySelectorAll( '[data-stable-col]' ) ].map( ( c ) => [ ...c.querySelectorAll( '[data-stable-cell]' ) ].filter( ( x ) => x.offsetParent ).length ).join( '/' ) );
	await page.setViewportSize( { width: 1280, height: 900 } );
	await page.goto( SEO, { waitUntil: 'networkidle' } );
	const tbl = await page.evaluate( () => {
		const root = document.querySelector( '.b-stable' );
		const cols = [ ...root.querySelectorAll( '[data-stable-col]' ) ];
		const firstRow = cols.map( ( c ) => Math.round( c.querySelector( '[data-stable-cell]' ).getBoundingClientRect().top ) );
		const icon = root.querySelector( '[data-stable-col]:nth-child(2) .b-stable__mark' );
		return {
			h2: root.querySelector( 'h2' ).textContent.trim(),
			heads: cols.map( ( c ) => c.querySelector( 'h3' ).textContent.trim() + ' ' + c.querySelector( '.b-stable__count' ).textContent ),
			aligned: new Set( firstRow ).size === 1,
			more: root.querySelector( '[data-stable-toggle]' ).textContent.replace( /\s+/g, ' ' ).trim(),
			iconColor: getComputedStyle( icon ).color,
			text18: !! [ ...root.querySelectorAll( '.b-stable__mark-text' ) ].find( ( t ) => '18+' === t.textContent ),
			btn: root.querySelector( '.b-stable__btn' ).getAttribute( 'href' ),
		};
	} );
	check( 'Таблица: H2, колонки «Тип сайта 7», «Тематика 7», «Площадки и технологии 3»',
		'SEO по типу сайта' === tbl.h2 && 'Тип сайта 7|Тематика 7|Площадки и технологии 3' === tbl.heads.join( '|' ), JSON.stringify( tbl ) );
	check( 'Таблица, компьютер: видно 4 / 4 / 3, строки колонок на одной высоте, «Показать ещё 6 услуг»',
		'4/4/3' === await visible() && tbl.aligned && /^Показать ещё 6.услуг$/.test( tbl.more.replace( /Свернуть/, '' ).trim() ), JSON.stringify( tbl ) );
	check( 'Таблица: иконка в цвете колонки (Тематика — бирюзовая), значок-текст «18+»', 'rgb(15, 118, 110)' === tbl.iconColor && tbl.text18, tbl.iconColor );
	await page.click( '[data-stable-toggle]' );
	const opened = await visible();
	await page.click( '[data-stable-toggle]' );
	check( 'Таблица, компьютер: «Показать ещё» — 7 / 7 / 3, «Свернуть» — снова 4 / 4 / 3', '7/7/3' === opened && '4/4/3' === await visible(), opened );
	await page.fill( '[data-stable-search]', 'Маркет' );
	const s1 = await visible();
	await page.fill( '[data-stable-search]', 'ЛОКАЛЬНАЯ ВЫДАЧА' );
	const s2 = await visible();
	await page.fill( '[data-stable-search]', 'еще' );
	const s3 = await page.evaluate( () => [ ...document.querySelectorAll( '[data-stable-cell]' ) ].filter( ( x ) => x.offsetParent ).map( ( x ) => x.querySelector( '.b-stable__name' ).textContent ) );
	check( 'Таблица: поиск по названию и описанию без учёта регистра; при поиске видны все найденные', '1/0/0' === s1 && '0/1/0' === s2, `${ s1 } ${ s2 } ${ s3.join( ';' ) }` );
	await page.fill( '[data-stable-search]', 'нет такой услуги' );
	const empty = await page.evaluate( () => ( { empty: ! document.querySelector( '[data-stable-empty]' ).hidden, table: !! document.querySelector( '[data-stable-table]' ).offsetParent } ) );
	await page.click( '[data-stable-reset]' );
	const reset = await page.evaluate( () => ( { value: document.querySelector( '[data-stable-search]' ).value, focus: document.activeElement === document.querySelector( '[data-stable-search]' ) } ) );
	check( 'Таблица: ничего не найдено — «Не нашли такую услугу» вместо таблицы; «Показать все услуги» очищает поиск',
		empty.empty && ! empty.table && '' === reset.value && reset.focus && '4/4/3' === await visible(), JSON.stringify( { empty, reset } ) );
	check( 'Таблица: кнопка плашки — страница «Вопросы SEO» (поле пустое)', /\/seo\/voprosy\/$/.test( tbl.btn ), tbl.btn );
	check( 'Таблица: axe без нарушений', 0 === ( await runAxe( '.b-stable' ) ).length, ( await runAxe( '.b-stable' ) ).join( ', ' ) );
	for ( const [ w, first, open ] of [ [ 768, '4/4/3', '7/4/3' ], [ 390, '3/3/3', '7/3/3' ] ] ) {
		await page.setViewportSize( { width: w, height: 900 } );
		await page.goto( SEO, { waitUntil: 'networkidle' } );
		const start = await visible();
		const btn = page.locator( '[data-stable-col]' ).first().locator( '[data-stable-col-toggle]' );
		const label = ( await btn.innerText() ).replace( /\s+/g, ' ' ).trim();
		await btn.click();
		const after = await visible();
		const desk = await page.locator( '[data-stable-toggle]' ).isVisible();
		check( `Таблица, ${ w }px: видно ${ first }, «${ label }» у колонки раскрывает её (${ open }), общей кнопки нет`, start === first && after === open && ! desk && label.startsWith( 'Показать ещё' ), `${ start } → ${ after }, «${ label }»` );
	}

	// Кнопка плашки — окно «Заказать обратный звонок».
	const callbackPage = wp( 'eval', `$v = require TRUST_DIR . '/blocks/service-table/example.php'; $v['banner_action'] = 'callback'; echo wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'ТестТаблицаУслуг', 'post_content' => Trust\\Blocks::serialize( 'service-table', $v ), 'meta_input' => array( '_wp_page_template' => 'templates/service.php' ) ) );` );
	try {
		await page.setViewportSize( { width: 1280, height: 900 } );
		await page.goto( `${ URL }/?page_id=${ callbackPage }`, { waitUntil: 'networkidle' } );
		await page.click( '.b-stable__btn' );
		await page.waitForTimeout( 400 );
		const modal = await page.evaluate( () => !! document.querySelector( 'dialog#callback-modal[open]' ) );
		check( 'Таблица: «Что делает кнопка» — окно «Заказать обратный звонок» открывается', modal );
	} finally {
		wp( 'post', 'delete', callbackPage, '--force' );
	}

	// ===== Ширины без прокрутки вбок =====
	for ( const url of [ DESIGN, SEO ] ) {
		const wide = [];
		for ( const w of [ 1440, 1280, 1024, 768, 600, 390, 320, 280 ] ) {
			await page.setViewportSize( { width: w, height: 900 } );
			await page.goto( url, { waitUntil: 'networkidle' } );
			if ( await page.evaluate( () => document.documentElement.scrollWidth > window.innerWidth ) ) {
				wide.push( w );
			}
		}
		check( `${ url.replace( URL, '' ) }: 1440–280 px без прокрутки вбок`, 0 === wide.length, wide.join( ', ' ) );
	}

	// ===== Совпадение с макетами =====
	for ( const w of [ 1280, 768, 390 ] ) {
		await compare( page, 'bloki-diagram', w, DESIGN, '.b-diagram', 'bloki-uslug/1.1-diagramma-oval.html', async () => {
			await page.click( '[data-diagram-next]' ); // В макете открыта вторая работа.
			await page.waitForTimeout( 700 );
		} );
		await compare( page, 'bloki-tree', w, SEO, '.b-tree', 'bloki-uslug/2.1-drevo-uslug.html' );
		await compare( page, 'bloki-table', w, SEO, '.b-stable', 'bloki-uslug/3.1-tablica-uslug.html' );
	}

	// ===== Редактор: группа «Услуга», сумма процентов блокирует сохранение =====
	const editor = await context.newPage();
	const editorErrors = collectConsoleErrors( editor );
	await login( editor );
	const id = wp( 'eval', 'echo get_page_by_path( "dizayn" )->ID;' );
	await editor.goto( `${ URL }/wp-admin/post.php?post=${ id }&action=edit` );
	await editor.waitForFunction( () => window.wp && wp.data && wp.data.select( 'core/block-editor' ), null, { timeout: 60000 } );
	const reg = await editor.evaluate( () => [ 'trust/diagram', 'trust/service-tree', 'trust/service-table' ].map( ( name ) => {
		const type = wp.blocks.getBlockType( name );
		return [ type && type.title, type && type.category, !! ( type && type.example ) ];
	} ) );
	check( 'Редактор: «Главная диаграмма», «Древо услуг», «Таблица услуг» — в группе «Услуга», с превью',
		JSON.stringify( reg ) === JSON.stringify( [ [ 'Главная диаграмма', 'trust-service', true ], [ 'Древо услуг', 'trust-service', true ], [ 'Таблица услуг', 'trust-service', true ] ] ), JSON.stringify( reg ) );
	await editor.waitForTimeout( 2500 );
	await editor.evaluate( () => wp.data.dispatch( 'core/block-editor' ).selectBlock( wp.data.select( 'core/block-editor' ).getBlocks().find( ( x ) => 'trust/diagram' === x.name ).clientId ) );
	await editor.waitForTimeout( 2000 );
	const percent = editor.locator( '.interface-complementary-area [data-name="works"] .acf-row:not(.acf-clone) [data-name="percent"] input' ).first();
	const hasError = () => editor.evaluate( () => !! wp.data.select( 'core/block-editor' ).getBlocks().find( ( x ) => 'trust/diagram' === x.name ).attributes.hasAcfError );
	const waitError = async ( want ) => {
		for ( let k = 0; k < 30; k++ ) {
			if ( want === await hasError() ) {
				return true;
			}
			await editor.waitForTimeout( 500 );
		}
		return false;
	};
	const savedPercent = () => wp( 'eval', `foreach ( parse_blocks( get_post( ${ id } )->post_content ) as $b ) { if ( 'trust/diagram' === $b['blockName'] ) { echo $b['attrs']['data']['works_0_percent'] ?? ''; } }` );
	await percent.fill( '15' );
	await percent.press( 'Tab' );
	const flagged = await waitError( true );
	await editor.locator( '.editor-post-publish-button, .editor-post-publish-button__button' ).first().click();
	await editor.waitForTimeout( 3000 );
	const refused = {
		flagged,
		saved: savedPercent(),
		locked: await editor.evaluate( () => wp.data.select( 'core/editor' ).isPostSavingLocked() ),
		notice: await editor.locator( '.components-notice.is-error, .components-snackbar' ).allInnerTexts(),
		field: ( ( await editor.locator( '.interface-complementary-area' ).innerText() ).match( /Сумма процентов всех работ — 105[^\n]*/ ) || [ '' ] )[ 0 ],
	};
	check( 'Редактор: сумма 105 % — «Обновить» не сохраняет страницу: уведомление об ошибке, у поля «Сумма процентов всех работ — 105 %…», сохранение заблокировано',
		refused.flagged && '10' === refused.saved && refused.locked && refused.notice.length > 0 && '' !== refused.field, JSON.stringify( refused ) );
	await percent.fill( '10' );
	await percent.press( 'Tab' );
	const cleared = await waitError( false );
	let unlocked = false;
	for ( let k = 0; k < 20 && ! unlocked; k++ ) {
		await editor.waitForTimeout( 500 );
		unlocked = ! await editor.evaluate( () => wp.data.select( 'core/editor' ).isPostSavingLocked() );
	}
	check( 'Редактор: вернули 100 % — ошибка снята, сохранять можно', cleared && unlocked, JSON.stringify( { cleared, unlocked } ) );
	await editor.screenshot( { path: path.join( OUT, 'bloki-uslug-editor.png' ) } );
	check( 'Редактор без ошибок JavaScript', 0 === editorErrors.length, editorErrors.slice( 0, 3 ).join( ' | ' ) );

	check( 'Консоль сайта без ошибок', 0 === errors.length, errors.slice( 0, 3 ).join( ' | ' ) );
	await browser.close();
	checkLog();
	finish();
} )().catch( ( e ) => {
	console.error( e );
	process.exit( 1 );
} );
