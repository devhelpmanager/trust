/**
 * Тест шага 5.9 — страница 404 (404.php, макет portfolio-blog-404/404.html).
 *
 * Запуск: node wp-theme/tests/notfound.js
 *
 * Проверяет ответ сервера 404 и noindex, первый экран (плашка, H1, текст, форма поиска, рисунок
 * «404»), поиск из формы, «Куда можно перейти» (6 ссылок из настроек со значками), «Популярное в
 * блоге» (3 статьи с наибольшим числом просмотров, карточки блога, плоская «Все статьи», строка
 * про битую ссылку с адресом почты), тексты и ссылки из «Настроек сайта → Страница 404»,
 * раскладку 1280 / 768 / 390, совпадение с макетом на 1280 / 768 / 390 px, ширины 1440–280,
 * axe-core, консоль и журнал WordPress.
 */

const path = require( 'path' );
const { launch, URL, OUT, check, finish, clearLog, checkLog, collectConsoleErrors, mockupUrl, comparePng, settle, isolate, wp, getSettings, setSettings } = require( './lib' );

const NF = `${ URL }/net-takoy-stranicy/`;
const MOCK = 'portfolio-blog-404/404.html';
const SETTINGS = [ 'nf_badge', 'nf_title', 'nf_text', 'nf_placeholder', 'nf_go_title', 'nf_links', 'nf_popular_title', 'nf_popular_all', 'nf_broken' ];
const LINKS = [
	[ 'home', 'Главная', 'Всё о нас и наших услугах', '/' ],
	[ 'search', 'SEO-продвижение', 'Рост трафика из Яндекса и Google', '/seo/' ],
	[ 'browser-code', 'Создание сайтов', 'Сайты, готовые к продвижению', '/sozdanie-saytov/' ],
	[ 'megaphone', 'Контекстная реклама', 'Заявки с первых дней', '/kontekstnaya-reklama/' ],
	[ 'briefcase', 'Портфолио', 'Кейсы с цифрами', '/portfolio/' ],
	[ 'phone', 'Контакты', 'Телефон, адрес и форма заявки', '/kontakty/' ],
];

const evalJson = ( php ) => JSON.parse( wp( 'eval', php ) );

/** Состояние страницы 404. */
function state( page ) {
	return page.evaluate( () => {
		const text = ( el ) => ( el ? el.textContent.replace( /\s+/g, ' ' ).trim() : null );
		const form = document.querySelector( '.nf-hero form' );
		const field = form && form.querySelector( 'input' );
		const label = field && document.querySelector( `label[for="${ field.id }"]` );
		const pop = document.querySelector( '.nf-popular' );
		const all = pop && pop.querySelector( '.more-grid__all' );
		const note = pop && pop.querySelector( '.more-grid__note' );
		return {
			title: document.title,
			robots: document.querySelector( 'meta[name="robots"]' ) ? document.querySelector( 'meta[name="robots"]' ).content : '',
			crumbs: !! document.querySelector( 'nav.breadcrumbs' ),
			badge: text( document.querySelector( '.nf-hero .hero-badge' ) ),
			h1: [ ...document.querySelectorAll( 'h1' ) ].map( text ),
			lead: text( document.querySelector( '.nf-hero__lead' ) ),
			art: document.querySelector( '.nf-hero__art svg' ) ? document.querySelector( '.nf-hero__art' ).getAttribute( 'aria-hidden' ) : null,
			form: form ? {
				role: form.getAttribute( 'role' ),
				aria: form.getAttribute( 'aria-label' ),
				method: form.getAttribute( 'method' ),
				action: form.getAttribute( 'action' ),
				name: field.name,
				type: field.type,
				required: field.required,
				value: field.value,
				placeholder: field.placeholder,
				label: text( label ),
				button: text( form.querySelector( 'button' ) ),
			} : null,
			goTitle: text( document.getElementById( 'nf-links-title' ) ),
			links: [ ...document.querySelectorAll( '.nf-link' ) ].map( ( a ) => ( {
				title: text( a.querySelector( '.nf-link__title' ) ),
				text: text( a.querySelector( '.nf-link__text' ) ),
				href: new URL( a.href ).pathname,
				target: a.getAttribute( 'target' ),
				d: [ ...a.querySelectorAll( '.nf-link__icon [d]' ) ].map( ( el ) => el.getAttribute( 'd' ) ),
			} ) ),
			popTitle: pop ? text( pop.querySelector( 'h2' ) ) : null,
			popular: pop ? [ ...pop.querySelectorAll( 'a.post-card' ) ].map( ( c ) => new URL( c.href ).pathname ) : [],
			all: all ? [ text( all ), new URL( all.href ).pathname, all.classList.contains( 'btn--flat' ) ] : null,
			note: note ? [ text( note ), note.querySelector( 'a' ) ? note.querySelector( 'a' ).getAttribute( 'href' ) : null ] : null,
		};
	} );
}

/**
 * Сравнение снимков темы и макета.
 *
 * @param {import('playwright').Page} page Страница.
 * @param {Object}                    o    name, width, theme, mock, css (общие правки для обоих снимков).
 */
async function compare( page, o ) {
	const base = path.join( OUT, `notfound-${ o.name }-${ o.width }` );
	await page.setViewportSize( { width: o.width, height: 900 } );
	for ( const [ url, sel, file ] of [ [ NF, o.theme, 'theme' ], [ mockupUrl( MOCK ), o.mock, 'mockup' ] ] ) {
		await page.goto( url, { waitUntil: 'networkidle' } );
		await settle( page );
		await page.mouse.move( 0, 0 );
		if ( o.css ) {
			await page.addStyleTag( { content: o.css } );
		}
		await isolate( page, sel );
		await page.waitForTimeout( 200 );
		await page.locator( sel ).first().screenshot( { path: `${ base }-${ file }.png` } );
	}
	const diff = comparePng( `${ base }-mockup.png`, `${ base }-theme.png`, `${ base }-diff.png` );
	check( `Макет ${ MOCK }, ${ o.name }, ${ o.width }px: совпадение (≤ 2 %)`, diff <= 2, `${ diff.toFixed( 2 ) } %` );
}

( async () => {
	clearLog();
	const browser = await launch();
	const page = await browser.newPage( { viewport: { width: 1280, height: 900 } } );
	const errors = collectConsoleErrors( page );
	// Ошибки загрузки файлов (картинки, стили, скрипты); сама страница 404 — ожидаемый ответ.
	const failed = [];
	page.on( 'response', ( r ) => r.status() >= 400 && 'document' !== r.request().resourceType() && ! r.url().startsWith( 'file:' ) && failed.push( `${ r.status() } ${ r.url() }` ) );
	const saved = getSettings( SETTINGS );
	const views = {};
	try {
		// ===== Ответ сервера =====
		const codes = [];
		for ( const p of [ '/net-takoy-stranicy/', '/blog/net-takoy-stati/', '/seo/net-takoy-uslugi/' ] ) {
			const res = await fetch( `${ URL }${ p }` );
			await res.text();
			codes.push( res.status );
		}
		check( 'Несуществующие адреса (страница, статья, подраздел услуги) — ответ сервера 404', codes.every( ( c ) => 404 === c ), codes.join( ', ' ) );

		// ===== Популярное: 3 статьи с наибольшим числом просмотров =====
		const posts = evalJson( `
			$out = array();
			foreach ( array( 'kak-chitat-otchet-audita', 'karta-sayta-sitemap', 'geo-podgotovka-sayta' ) as $slug ) {
				$p = get_page_by_path( $slug, OBJECT, 'post' );
				$out[ $slug ] = array( 'id' => $p->ID, 'path' => wp_parse_url( get_permalink( $p ), PHP_URL_PATH ), 'views' => get_post_meta( $p->ID, Trust\\Blog::VIEWS, true ) );
			}
			echo wp_json_encode( $out );
		` );
		Object.values( posts ).forEach( ( p ) => ( views[ p.id ] = p.views ) );
		wp( 'eval', `update_post_meta( ${ posts[ 'kak-chitat-otchet-audita' ].id }, Trust\\Blog::VIEWS, 99999 ); update_post_meta( ${ posts[ 'karta-sayta-sitemap' ].id }, Trust\\Blog::VIEWS, 99998 ); delete_post_meta( ${ posts[ 'geo-podgotovka-sayta' ].id }, Trust\\Blog::VIEWS );` );
		const expect = evalJson( `
			$out = array( 'blog' => wp_parse_url( Trust\\Blog::index_url(), PHP_URL_PATH ), 'email' => Trust\\Contacts::emails()[0]['email'], 'top' => wp_parse_url( get_permalink( get_page_by_path( 'robots-txt-proverka', OBJECT, 'post' ) ), PHP_URL_PATH ), 'd' => array() );
			foreach ( array( 'home', 'search', 'browser-code', 'megaphone', 'briefcase', 'phone', 'arrow-right' ) as $icon ) {
				ob_start();
				Trust\\Icons::render( $icon );
				preg_match_all( '/ d="([^"]+)"/', ob_get_clean(), $m );
				$out['d'][ $icon ] = $m[1];
			}
			echo wp_json_encode( $out );
		` );

		// ===== Первый экран =====
		await page.goto( NF, { waitUntil: 'networkidle' } );
		const s = await state( page );
		check( 'Title «Страница не найдена — [Бренд]», noindex, follow; крошек нет (как в макете)',
			'Страница не найдена — [Бренд]' === s.title && /noindex/.test( s.robots ) && /follow/.test( s.robots ) && ! /nofollow/.test( s.robots ) && ! s.crumbs,
			JSON.stringify( [ s.title, s.robots, s.crumbs ] ) );
		check( 'Первый экран: плашка «Ошибка 404», один H1 «Страница не найдена», текст из макета, рисунок «404» с лупой (скрыт от скринридеров)',
			'Ошибка 404' === s.badge && JSON.stringify( s.h1 ) === JSON.stringify( [ 'Страница не найдена' ] ) && /^Возможно, страницу удалили или в адресе опечатка\./.test( s.lead ) && 'true' === s.art,
			JSON.stringify( [ s.badge, s.h1, s.lead, s.art ] ) );
		check( 'Форма поиска: role="search", GET на главную, поле s (type=search, обязательное, пустое), подпись «Что вы искали?» для скринридеров, подсказка «Например, SEO-аудит», кнопка «Найти»',
			s.form && 'search' === s.form.role && 'Поиск по сайту' === s.form.aria && 'get' === s.form.method && `${ URL }/` === s.form.action && 's' === s.form.name && 'search' === s.form.type && s.form.required &&
				'' === s.form.value && 'Что вы искали?' === s.form.label && 'Например, SEO-аудит' === s.form.placeholder && 'Найти' === s.form.button,
			JSON.stringify( s.form ) );
		await page.fill( '.nf-hero input[name="s"]', 'robots' );
		await Promise.all( [ page.waitForURL( /\?s=robots$/ ), page.press( '.nf-hero input[name="s"]', 'Enter' ) ] );
		const found = await page.evaluate( () => [ document.querySelector( 'h1' ).textContent.trim(), document.querySelectorAll( '.materials .material' ).length ] );
		check( 'Поиск из формы: переход на /?s=robots — страница результатов поиска', 'Поиск: «robots»' === found[ 0 ] && found[ 1 ] > 0, JSON.stringify( found ) );
		await page.goto( NF, { waitUntil: 'networkidle' } );
		await page.click( '.nf-hero button' );
		const stayed = await page.evaluate( () => [ location.href, document.querySelector( '.nf-hero input' ).validity.valueMissing ] );
		check( 'Пустой запрос не отправляется (поле обязательное)', NF === stayed[ 0 ] && stayed[ 1 ], JSON.stringify( stayed ) );

		// ===== Куда можно перейти =====
		const links = s.links.map( ( l ) => [ l.title, l.text, l.href ] );
		check( '«Куда можно перейти»: H2 и 6 карточек-ссылок из настроек (заголовок, подпись, адрес страницы)',
			'Куда можно перейти' === s.goTitle && JSON.stringify( links ) === JSON.stringify( LINKS.map( ( l ) => l.slice( 1 ) ) ) && s.links.every( ( l ) => null === l.target ),
			JSON.stringify( [ s.goTitle, links ] ) );
		check( 'Значки ссылок — выбранные в настройках (дом, лупа, браузер, рупор, портфель, телефон)',
			s.links.every( ( l, i ) => JSON.stringify( l.d ) === JSON.stringify( expect.d[ LINKS[ i ][ 0 ] ] ) && l.d.length > 0 ),
			JSON.stringify( s.links.map( ( l ) => l.d.length ) ) );

		// ===== Популярное в блоге =====
		check( '«Популярное в блоге»: 3 статьи с наибольшим числом просмотров, по убыванию (карточки блога)',
			'Популярное в блоге' === s.popTitle && JSON.stringify( s.popular ) === JSON.stringify( [ posts[ 'kak-chitat-otchet-audita' ].path, posts[ 'karta-sayta-sitemap' ].path, expect.top ] ),
			JSON.stringify( [ s.popTitle, s.popular ] ) );
		check( '«Все статьи» — плоская кнопка общей секции «Все …», ведёт в блог; под карточками — «Нашли битую ссылку? Напишите на …» со ссылкой на почту из «Контактов»',
			s.all && 'Все статьи' === s.all[ 0 ] && expect.blog === s.all[ 1 ] && s.all[ 2 ] && s.note && `Нашли битую ссылку? Напишите на ${ expect.email }, откуда вы пришли, — исправим.` === s.note[ 0 ] && `mailto:${ expect.email }` === s.note[ 1 ],
			JSON.stringify( [ s.all, s.note ] ) );

		// ===== Тексты и ссылки из настроек =====
		setSettings( {
			nf_badge: 'Ошибочка', nf_title: 'Тут ничего нет', nf_text: 'Другой текст.', nf_placeholder: 'Например, контекст', nf_go_title: 'Разделы сайта',
			nf_popular_title: 'Читают чаще всего', nf_popular_all: 'Весь блог', nf_broken: '-',
			nf_links: [
				{ icon: 'chat', title: 'Блог', text: '', link: { title: '', url: `${ URL }/blog/`, target: '_blank' } },
				{ icon: 'no-such-icon', title: 'Вакансии', text: 'Работа у нас', link: { title: '', url: `${ URL }/o-nas/karera/`, target: '' } },
				{ icon: 'home', title: 'Без адреса', text: 'Не показывается', link: { title: '', url: '', target: '' } },
			],
		} );
		await page.goto( NF, { waitUntil: 'networkidle' } );
		const t = await state( page );
		check( 'Настройки «Страница 404»: плашка, H1, текст, подсказка в поле, заголовки разделов и «Все статьи»',
			'Ошибочка' === t.badge && 'Тут ничего нет' === t.h1[ 0 ] && 'Другой текст.' === t.lead && 'Например, контекст' === t.form.placeholder && 'Разделы сайта' === t.goTitle && 'Читают чаще всего' === t.popTitle && 'Весь блог' === t.all[ 0 ],
			JSON.stringify( [ t.badge, t.h1, t.lead, t.form.placeholder, t.goTitle, t.popTitle, t.all ] ) );
		check( 'Ссылки из настроек: строка без адреса не выводится, «новая вкладка» — target=_blank, неизвестный значок — стрелка; «-» в строке про битую ссылку — строки нет',
			2 === t.links.length && 'Блог' === t.links[ 0 ].title && '_blank' === t.links[ 0 ].target && null === t.links[ 0 ].text && JSON.stringify( t.links[ 0 ].d ) === JSON.stringify( evalJson( "ob_start(); Trust\\Icons::render( 'chat' ); preg_match_all( '/ d=\"([^\"]+)\"/', ob_get_clean(), $m ); echo wp_json_encode( $m[1] );" ) ) &&
				JSON.stringify( t.links[ 1 ].d ) === JSON.stringify( expect.d[ 'arrow-right' ] ) && null === t.note,
			JSON.stringify( [ t.links, t.note ] ) );
		setSettings( { nf_links: [] } );
		await page.goto( NF, { waitUntil: 'networkidle' } );
		const none = await page.evaluate( () => [ !! document.querySelector( '.nf-links' ), !! document.querySelector( '.nf-popular' ) ] );
		check( 'Нет ссылок в настройках — раздела «Куда можно перейти» нет, «Популярное» остаётся', ! none[ 0 ] && none[ 1 ], JSON.stringify( none ) );
		setSettings( Object.fromEntries( SETTINGS.map( ( n ) => [ n, saved[ n ] || '' ] ) ) );

		// ===== Раскладка =====
		const layout = {};
		for ( const width of [ 1280, 768, 390 ] ) {
			await page.setViewportSize( { width, height: 900 } );
			await page.goto( NF, { waitUntil: 'networkidle' } );
			layout[ width ] = await page.evaluate( () => {
				const r = ( el ) => el.getBoundingClientRect();
				const cols = ( list ) => new Set( [ ...list.children ].filter( ( li ) => li.offsetParent ).map( ( li ) => Math.round( r( li ).left ) ) ).size;
				const art = r( document.querySelector( '.nf-hero__art' ) );
				const txt = r( document.querySelector( '.nf-hero__text' ) );
				const field = r( document.querySelector( '.nf-hero input' ) );
				const btn = r( document.querySelector( '.nf-hero button' ) );
				const box = document.querySelector( '.nf-hero .hero-box' );
				return {
					art: art.left >= txt.right ? 'right' : ( art.bottom <= txt.top ? 'above' : 'other' ),
					links: cols( document.querySelector( '.nf-links__list' ) ),
					popular: cols( document.querySelector( '.nf-popular__list' ) ),
					shown: [ ...document.querySelector( '.nf-popular__list' ).children ].filter( ( li ) => li.offsetParent ).length,
					form: Math.abs( btn.top - field.top ) < 1 ? 'row' : ( btn.top >= field.bottom && Math.abs( btn.width - field.width ) < 1 ? 'column' : 'other' ),
					radius: getComputedStyle( box ).borderTopLeftRadius,
					boxWidth: Math.round( r( box ).width ),
					all: ( () => {
						const a = r( document.querySelector( '.nf-popular .more-grid__all' ) );
						const h = r( document.querySelector( '.nf-popular h2' ) );
						const list = r( document.querySelector( '.nf-popular__list' ) );
						return a.top >= list.bottom ? `below:${ Math.round( a.width ) }` : ( a.left >= h.right ? 'right' : 'other' );
					} )(),
					overflow: document.documentElement.scrollWidth > innerWidth,
				};
			} );
		}
		check( 'Компьютер 1280: рисунок справа от текста, форма в строку, ссылки в 3 колонки, «Популярное» — 3 карточки, «Все статьи» справа от заголовка',
			'right' === layout[ 1280 ].art && 'row' === layout[ 1280 ].form && 3 === layout[ 1280 ].links && 3 === layout[ 1280 ].popular && 3 === layout[ 1280 ].shown && 'right' === layout[ 1280 ].all,
			JSON.stringify( layout[ 1280 ] ) );
		check( 'Планшет 768: рисунок над текстом, ссылки в 2 колонки, «Популярное» — 2 карточки (третья скрыта, как в макете)',
			'above' === layout[ 768 ].art && 'row' === layout[ 768 ].form && 2 === layout[ 768 ].links && 2 === layout[ 768 ].popular && 2 === layout[ 768 ].shown,
			JSON.stringify( layout[ 768 ] ) );
		check( 'Телефон 390: карточка первого экрана во всю ширину без скруглений, рисунок над текстом, поле и кнопка — друг под другом, ссылки и статьи — в колонку (3 статьи), «Все статьи» — под карточками во всю ширину; без прокрутки вбок',
			'above' === layout[ 390 ].art && 'column' === layout[ 390 ].form && '0px' === layout[ 390 ].radius && 390 === layout[ 390 ].boxWidth && 1 === layout[ 390 ].links && 1 === layout[ 390 ].popular && 3 === layout[ 390 ].shown &&
				'below:350' === layout[ 390 ].all && ! layout[ 390 ].overflow,
			JSON.stringify( layout[ 390 ] ) );

		// ===== Сверка с макетом =====
		// Карточки «Популярного» — карточки блога (одни на весь сайт; в макете упрощённые): при сверке
		// список заменён одинаковой заглушкой и в теме, и в макете (сами карточки проверены выше).
		const listStub = '.nf-popular__list, .dc-pop { display: block !important; height: 120px; } .nf-popular__list > li, .dc-pop > li { display: none !important; }';
		for ( const width of [ 1280, 768, 390 ] ) {
			await compare( page, { name: 'hero', width, theme: '.nf-hero', mock: 'main > section.dc-hero-sec' } );
			await compare( page, { name: 'links', width, theme: '.nf-links', mock: 'section[aria-labelledby="go-title"]' } );
			await compare( page, { name: 'popular', width, theme: '.nf-popular', mock: 'section[aria-labelledby="pop-title"]', css: listStub } );
		}

		// ===== Ширины, доступность, консоль =====
		const overflow = [];
		for ( const w of [ 1440, 1280, 1024, 768, 600, 390, 320, 280 ] ) {
			await page.setViewportSize( { width: w, height: 800 } );
			await page.goto( NF, { waitUntil: 'networkidle' } );
			if ( await page.evaluate( () => document.documentElement.scrollWidth > window.innerWidth ) ) {
				overflow.push( w );
			}
		}
		check( 'Ширины 1440–280: без прокрутки вбок', 0 === overflow.length, overflow.join( ', ' ) );
		for ( const width of [ 1280, 390 ] ) {
			await page.setViewportSize( { width, height: 900 } );
			await page.goto( NF, { waitUntil: 'networkidle' } );
			await page.addScriptTag( { path: require.resolve( 'axe-core' ) } );
			const axe = await page.evaluate( async () => ( await window.axe.run( document, { resultTypes: [ 'violations' ] } ) ).violations.filter( ( v ) => [ 'critical', 'serious' ].includes( v.impact ) ).map( ( v ) => `${ v.id }: ${ v.nodes.map( ( n ) => n.target.join( ' ' ) ).slice( 0, 3 ).join( ', ' ) }` ) );
			check( `axe, ${ width }px: нет нарушений critical/serious`, 0 === axe.length, axe.join( ' | ' ) );
		}
		// Браузер пишет в консоль «Failed to load resource: 404» про саму страницу 404 — это её ответ.
		const real = errors.filter( ( e ) => ! ( e.startsWith( `${ NF }: Failed to load resource` ) && / 404 /.test( e ) ) );
		check( 'Консоль браузера без ошибок, все файлы страницы загружаются', 0 === real.length && 0 === failed.length, [ ...real, ...failed ].slice( 0, 3 ).join( ' | ' ) );
	} finally {
		setSettings( Object.fromEntries( SETTINGS.map( ( n ) => [ n, saved[ n ] || '' ] ) ) );
		const restore = Object.entries( views ).map( ( [ id, v ] ) => ( '' === v ? `delete_post_meta( ${ id }, Trust\\Blog::VIEWS );` : `update_post_meta( ${ id }, Trust\\Blog::VIEWS, ${ Number( v ) } );` ) ).join( ' ' );
		if ( restore ) {
			wp( 'eval', restore );
		}
	}
	checkLog();
	await browser.close();
	finish();
} )().catch( ( e ) => {
	console.error( e );
	process.exit( 1 );
} );
