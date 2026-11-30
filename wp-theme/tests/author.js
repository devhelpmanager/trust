/**
 * Тест шага 5.6 — страница сотрудника и автора (single-team.php, author.php, макет
 * seo-blog/avtor.html).
 *
 * Запуск: node wp-theme/tests/author.js
 *
 * Демо: старший SEO-специалист (/komanda/seo-senior/) — автор 12 статей из «Статей автора» макета,
 * «Об авторе» и «Пишет о» из макета, четыре соцсети. Проверяет первый экран (крошки, фото, соцсети
 * с официальными значками, плашка, H1, должность, «Об авторе», «Пишет о» — теги ссылками и свои
 * темы, цифры «статей в блоге» и «лет в SEO»), «Статьи автора» (12 на странице, пагинация
 * /page/N/, canonical, 404 за пределами списка), 301 с архива автора WordPress, архив автора без
 * сотрудника (тот же вид по данным пользователя), сотрудника без статей, ProfilePage → Person
 * (и автор статьи — тот же Person), тексты из настроек, раскладку 1280 / 390 / 360, ширины
 * 1440–280, совпадение с макетом на 1280 / 768 / 390 px, axe-core, консоль и журнал WordPress.
 */

const path = require( 'path' );
const { launch, URL, OUT, check, finish, clearLog, checkLog, collectConsoleErrors, mockupUrl, comparePng, settle, isolate, wp, getSettings, setSettings } = require( './lib' );

const AUTHOR = `${ URL }/komanda/seo-senior/`;
const SETTINGS = [ 'tpl_author_label', 'tpl_author_posts' ];
const MOCK = 'seo-blog/avtor.html';

const evalJson = ( php ) => JSON.parse( wp( 'eval', php ) );

/** Состояние страницы автора. */
function state( page ) {
	return page.evaluate( () => {
		const text = ( el ) => ( el ? el.textContent.replace( /\s+/g, ' ' ).trim() : null );
		const img = document.querySelector( '.author-side__img' );
		return {
			crumbs: [ ...document.querySelectorAll( '.author-hero__crumbs li' ) ].map( text ).filter( ( t ) => '/' !== t ),
			crumbLinks: [ ...document.querySelectorAll( '.author-hero__crumbs a' ) ].map( ( a ) => new URL( a.href ).pathname ),
			h1: [ ...document.querySelectorAll( 'h1' ) ].map( text ),
			label: text( document.querySelector( '.author-main__label' ) ),
			role: text( document.querySelector( '.author-main__role' ) ),
			photo: img ? [ img.alt, img.getAttribute( 'fetchpriority' ), img.getAttribute( 'loading' ) ] : null,
			initials: text( document.querySelector( '.author-side__initials' ) ),
			about: [ ...document.querySelectorAll( '.author-main__about > p' ) ].map( text ),
			socialTitle: text( document.getElementById( 'author-social-title' ) ),
			socialList: document.querySelector( '.author-socials' ) ? document.querySelector( '.author-socials' ).getAttribute( 'aria-labelledby' ) : null,
			socials: [ ...document.querySelectorAll( '.author-social' ) ].map( ( a ) => [ text( a ), a.href, a.target, a.rel, !! a.querySelector( '.author-social__icon svg' ) ] ),
			topicsTitle: text( document.getElementById( 'author-topics-title' ) ),
			topics: [ ...document.querySelectorAll( '.author-topic' ) ].map( ( el ) => [ text( el ), 'A' === el.tagName ? new URL( el.href ).pathname : '' ] ),
			stats: [ ...document.querySelectorAll( '.author-stats__item' ) ].map( ( el ) => [ text( el.querySelector( 'dd' ) ), text( el.querySelector( 'dt' ) ) ] ),
			listTitle: text( document.getElementById( 'posts-title' ) ),
			listPage: text( document.querySelector( '.author-posts .post-list__page' ) ),
			cards: [ ...document.querySelectorAll( '.author-posts .post-card' ) ].map( ( a ) => new URL( a.href ).pathname ),
			pager: [ ...document.querySelectorAll( '.author-posts .pager a' ) ].map( ( a ) => new URL( a.href ).pathname + new URL( a.href ).hash ),
			pagerLabel: document.querySelector( '.author-posts .pager' ) ? document.querySelector( '.author-posts .pager' ).getAttribute( 'aria-label' ) : null,
			canonical: document.querySelector( 'link[rel="canonical"]' ) ? new URL( document.querySelector( 'link[rel="canonical"]' ).href ).pathname : null,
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
	const base = path.join( OUT, `author-${ o.name }-${ o.width }` );
	await page.setViewportSize( { width: o.width, height: 900 } );
	await page.goto( AUTHOR, { waitUntil: 'networkidle' } );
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

/** Ответ без перехода по редиректу: [код, путь Location]. */
async function head( page, url ) {
	const res = await page.request.get( url, { maxRedirects: 0 } );
	const location = res.headers().location;
	return [ res.status(), location ? new globalThis.URL( location, URL ).pathname : '' ];
}

( async () => {
	clearLog();
	const browser = await launch();
	const page = await browser.newPage( { viewport: { width: 1280, height: 900 } } );
	const errors = collectConsoleErrors( page );
	const saved = getSettings( SETTINGS );
	const temp = { posts: [], users: [] };
	try {
		const expect = evalJson( `
			$member = get_page_by_path( 'seo-senior', OBJECT, 'team' );
			$user   = (int) get_post_meta( $member->ID, 'trust_user', true );
			$posts  = get_posts( array( 'post_type' => 'post', 'author' => $user, 'numberposts' => -1, 'orderby' => array( 'date' => 'DESC', 'ID' => 'DESC' ) ) );
			$tag    = static fn( string $slug ): string => (string) wp_parse_url( get_term_link( get_term_by( 'slug', $slug, 'post_tag' ) ), PHP_URL_PATH );
			echo wp_json_encode( array(
				'user'  => $user,
				'login' => get_userdata( $user )->user_nicename,
				'years' => Trust\\Team::experience_years( $member->ID ),
				'posts' => array_map( static fn( $p ) => wp_parse_url( get_permalink( $p ), PHP_URL_PATH ), $posts ),
				'tags'  => array( $tag( 'tehnicheskiy-audit' ), $tag( 'indeksaciya' ), $tag( 'robots-txt' ) ),
				'blog'  => wp_parse_url( get_permalink( get_option( 'page_for_posts' ) ), PHP_URL_PATH ),
			) );
		` );

		// ===== Первый экран =====
		await page.goto( AUTHOR, { waitUntil: 'networkidle' } );
		const s = await state( page );
		check( 'Крошки «Главная / Сотрудники / [Имя Фамилия]» («Сотрудники» → страница «Команда»), один H1 — имя, плашка «Автор блога», должность',
			JSON.stringify( s.crumbs ) === JSON.stringify( [ 'Главная', 'Сотрудники', '[Имя Фамилия]' ] ) && JSON.stringify( s.crumbLinks ) === JSON.stringify( [ '/', '/komanda/' ] ) &&
				JSON.stringify( s.h1 ) === JSON.stringify( [ '[Имя Фамилия]' ] ) && 'Автор блога' === s.label && 'Старший SEO-специалист' === s.role,
			JSON.stringify( [ s.crumbs, s.crumbLinks, s.h1, s.label, s.role ] ) );
		check( 'Фото: alt «Фото: имя, должность», загружается сразу (первый экран)',
			s.photo && 'Фото: [Имя Фамилия], старший SEO-специалист' === s.photo[ 0 ] && 'high' === s.photo[ 1 ] && 'eager' === s.photo[ 2 ],
			JSON.stringify( s.photo ) );
		check( '«Об авторе» — три абзаца из поля сотрудника (как в макете)',
			3 === s.about.length && /^\[Имя\] отвечает в \[Бренд\] за техническое SEO/.test( s.about[ 0 ] ) && '[Образование, сертификаты, выступления на конференциях]' === s.about[ 2 ],
			JSON.stringify( s.about ) );
		check( '«Соцсети автора»: 4 ссылки с официальными значками, в новой вкладке (rel="me noopener"), список подписан заголовком',
			'Соцсети автора' === s.socialTitle && 'author-social-title' === s.socialList &&
				JSON.stringify( s.socials.map( ( x ) => x[ 0 ] ) ) === JSON.stringify( [ 'Telegram', 'Facebook', 'Instagram', 'YouTube' ] ) &&
				s.socials.every( ( x ) => /^https:\/\//.test( x[ 1 ] ) && '_blank' === x[ 2 ] && 'me noopener' === x[ 3 ] && x[ 4 ] ),
			JSON.stringify( s.socials ) );
		check( '«Пишет о»: теги — ссылки на их страницы, затем свои темы (без ссылок)',
			'Пишет о' === s.topicsTitle && JSON.stringify( s.topics ) === JSON.stringify( [
				[ 'технический аудит', expect.tags[ 0 ] ], [ 'индексация', expect.tags[ 1 ] ], [ 'robots.txt', expect.tags[ 2 ] ], [ 'Скорость загрузки', '' ], [ 'Микроразметка', '' ],
			] ),
			JSON.stringify( s.topics ) );
		check( 'Цифры: «12 статей в блоге» (авто по связанному пользователю), «N лет в SEO» (стаж из года начала)',
			JSON.stringify( s.stats ) === JSON.stringify( [ [ '12', 'статей в блоге' ], [ String( expect.years ), 'лет в SEO' ] ] ),
			JSON.stringify( s.stats ) );

		// ===== Статьи автора =====
		check( '«Статьи автора»: H2, «Страница 1 из 1», 12 карточек — статьи автора, новые первыми; одна страница — без пагинации',
			'Статьи автора' === s.listTitle && 'Страница 1 из 1' === s.listPage && JSON.stringify( s.cards ) === JSON.stringify( expect.posts.slice( 0, 12 ) ) && 0 === s.pager.length,
			JSON.stringify( [ s.listTitle, s.listPage, s.cards.length, s.pager ] ) );
		check( 'Canonical первой страницы — адрес сотрудника', '/komanda/seo-senior/' === s.canonical, s.canonical );

		// ===== Микроразметка =====
		const pg = s.graph.find( ( n ) => 'ProfilePage' === n[ '@type' ] );
		const person = s.graph.find( ( n ) => 'Person' === n[ '@type' ] );
		const list = s.graph.find( ( n ) => 'ItemList' === n[ '@type' ] );
		check( 'Микроразметка: ProfilePage → mainEntity Person (имя, должность, фото, описание, sameAs, knowsAbout, worksFor → организация); статьи — ItemList (12)',
			pg && person && list && pg.mainEntity[ '@id' ] === person[ '@id' ] && /\/komanda\/seo-senior\/#person$/.test( person[ '@id' ] ) &&
				'[Имя Фамилия]' === person.name && 'Старший SEO-специалист' === person.jobTitle && person.image && 'ImageObject' === person.image[ '@type' ] &&
				/^\[Имя\] отвечает/.test( person.description ) && 4 === person.sameAs.length && 5 === person.knowsAbout.length &&
				/#organization$/.test( person.worksFor[ '@id' ] ) && 12 === list.numberOfItems && pg.hasPart[ '@id' ] === list[ '@id' ],
			JSON.stringify( [ pg && pg.mainEntity, person ] ).slice( 0, 400 ) );
		await page.goto( `${ URL }${ expect.posts[ 0 ] }`, { waitUntil: 'networkidle' } );
		const articleAuthor = await page.evaluate( () => {
			const graph = [ ...document.querySelectorAll( 'script[type="application/ld+json"]' ) ].flatMap( ( x ) => JSON.parse( x.textContent )[ '@graph' ] || [] );
			const post = graph.find( ( n ) => 'BlogPosting' === n[ '@type' ] );
			return post && post.author ? post.author[ '@id' ] : null;
		} );
		check( 'Автор статьи в BlogPosting — тот же Person ({сотрудник}#person)', /\/komanda\/seo-senior\/#person$/.test( articleAuthor || '' ), articleAuthor );

		// ===== Редирект архива автора =====
		const redirect = await head( page, `${ URL }/blog/author/${ expect.login }/` );
		check( 'Архив автора WordPress (/blog/author/<логин>/) — 301 на страницу сотрудника', 301 === redirect[ 0 ] && '/komanda/seo-senior/' === redirect[ 1 ], JSON.stringify( redirect ) );

		// ===== Пагинация: 13-я статья =====
		temp.posts.push( Number( wp( 'eval', `echo wp_insert_post( array( 'post_type' => 'post', 'post_status' => 'publish', 'post_author' => ${ expect.user }, 'post_title' => 'Тестовая статья автора', 'post_name' => 'test-author-5-6', 'post_content' => 'Текст.', 'post_date' => '2019-01-01 10:00:00' ) );` ) ) );
		await page.goto( AUTHOR, { waitUntil: 'networkidle' } );
		const p1 = await state( page );
		const p2resp = await page.goto( `${ AUTHOR }page/2/`, { waitUntil: 'networkidle' } );
		const p2 = await state( page );
		check( '13 статей: на первой странице 12 и пагинация «Страницы статей автора» со ссылкой /komanda/seo-senior/page/2/#posts; «13 статей в блоге»',
			12 === p1.cards.length && 'Страница 1 из 2' === p1.listPage && 'Страницы статей автора' === p1.pagerLabel && p1.pager.includes( '/komanda/seo-senior/page/2/#posts' ) && '13' === p1.stats[ 0 ][ 0 ],
			JSON.stringify( [ p1.cards.length, p1.listPage, p1.pager ] ) );
		check( 'Вторая страница /komanda/seo-senior/page/2/: 200 (без редиректа на сотрудника), «Страница 2 из 2», одна карточка, свой canonical, тот же первый экран',
			200 === p2resp.status() && '/komanda/seo-senior/page/2/' === new globalThis.URL( page.url() ).pathname && 'Страница 2 из 2' === p2.listPage &&
				JSON.stringify( p2.cards ) === JSON.stringify( [ '/blog/test-author-5-6/' ] ) && '/komanda/seo-senior/page/2/' === p2.canonical && JSON.stringify( p2.h1 ) === JSON.stringify( [ '[Имя Фамилия]' ] ),
			JSON.stringify( [ p2resp.status(), page.url(), p2.listPage, p2.cards, p2.canonical ] ) );
		const p3 = await page.request.get( `${ AUTHOR }page/3/`, { maxRedirects: 0 } );
		const redirect2 = await head( page, `${ URL }/blog/author/${ expect.login }/page/2/` );
		check( 'За пределами списка (/page/3/) — 404; архив автора, страница 2 — 301 на /komanda/seo-senior/page/2/',
			404 === p3.status() && 301 === redirect2[ 0 ] && '/komanda/seo-senior/page/2/' === redirect2[ 1 ],
			JSON.stringify( [ p3.status(), redirect2 ] ) );
		wp( 'eval', `wp_delete_post( ${ temp.posts[ 0 ] }, true );` );
		temp.posts = [];
		const gone = await page.request.get( `${ AUTHOR }page/2/`, { maxRedirects: 0 } );
		check( 'Снова 12 статей — /page/2/ отдаёт 404 (а не страницу сотрудника)', 404 === gone.status(), String( gone.status() ) );

		// ===== Архив автора без сотрудника =====
		const made = evalJson( `
			$user = wp_insert_user( array( 'user_login' => 'test-author-5-6', 'user_pass' => wp_generate_password( 24 ), 'user_email' => 'test-author-5-6@example.invalid', 'display_name' => 'Тестовый Автор', 'description' => 'Пишу тесты для темы.', 'role' => 'author' ) );
			$posts = array();
			for ( $i = 1; $i <= 2; $i++ ) {
				$posts[] = wp_insert_post( array( 'post_type' => 'post', 'post_status' => 'publish', 'post_author' => $user, 'post_title' => 'Статья тестового автора ' . $i, 'post_name' => 'test-author-5-6-' . $i, 'post_content' => 'Текст.', 'post_date' => '2019-01-0' . $i . ' 10:00:00' ) );
			}
			echo wp_json_encode( array( 'user' => $user, 'posts' => $posts ) );
		` );
		temp.users.push( made.user );
		temp.posts.push( ...made.posts );
		const plainResp = await page.goto( `${ URL }/blog/author/test-author-5-6/`, { waitUntil: 'networkidle' } );
		const plain = await state( page );
		const plainPerson = plain.graph.find( ( n ) => 'Person' === n[ '@type' ] );
		check( 'Автор без сотрудника: 200, тот же вид — крошки «Главная / Блог / Имя», H1 — имя, «Автор блога», инициалы вместо фото, «Биографические сведения», «2 статьи в блоге», 2 карточки',
			200 === plainResp.status() && JSON.stringify( plain.crumbs ) === JSON.stringify( [ 'Главная', 'Блог', 'Тестовый Автор' ] ) && plain.crumbLinks[ 1 ] === expect.blog &&
				JSON.stringify( plain.h1 ) === JSON.stringify( [ 'Тестовый Автор' ] ) && 'Автор блога' === plain.label && 'ТА' === plain.initials && null === plain.photo &&
				JSON.stringify( plain.about ) === JSON.stringify( [ 'Пишу тесты для темы.' ] ) && JSON.stringify( plain.stats ) === JSON.stringify( [ [ '2', 'статьи в блоге' ] ] ) &&
				2 === plain.cards.length && 0 === plain.socials.length && 0 === plain.topics.length && null === plain.role,
			JSON.stringify( [ plainResp.status(), plain.crumbs, plain.h1, plain.label, plain.initials, plain.about, plain.stats, plain.cards ] ) );
		check( 'Автор без сотрудника: ProfilePage → Person (имя, описание, без worksFor)',
			!! plain.graph.find( ( n ) => 'ProfilePage' === n[ '@type' ] ) && plainPerson && 'Тестовый Автор' === plainPerson.name && 'Пишу тесты для темы.' === plainPerson.description && ! plainPerson.worksFor,
			JSON.stringify( plainPerson ) );
		wp( 'eval', `foreach ( array( ${ temp.posts.join( ',' ) } ) as $id ) { wp_delete_post( $id, true ); } require_once ABSPATH . 'wp-admin/includes/user.php'; wp_delete_user( ${ made.user } );` );
		temp.posts = [];
		temp.users = [];

		// ===== Сотрудник без статей =====
		await page.goto( `${ URL }/komanda/seo-specialist-2/`, { waitUntil: 'networkidle' } );
		const staff = await state( page );
		const staffYears = evalJson( "$y = (int) Trust\\Team::experience_years( get_page_by_path( 'seo-specialist-2', OBJECT, 'team' )->ID ); echo wp_json_encode( array( (string) $y, Trust\\Team::years_word( $y ) . ' в SEO' ) );" );
		check( 'Сотрудник без статей: плашка — отдел («SEO»), цифра — только стаж, без «Статей автора», соцсетей и «Пишет о»',
			'SEO' === staff.label && JSON.stringify( staff.stats ) === JSON.stringify( [ staffYears ] ) &&
				null === staff.listTitle && 0 === staff.socials.length && 0 === staff.topics.length && 'SEO-специалист' === staff.role,
			JSON.stringify( [ staff.label, staff.stats, staff.listTitle ] ) );

		// ===== Тексты из настроек =====
		setSettings( { tpl_author_label: 'Эксперт блога', tpl_author_posts: 'Публикации' } );
		await page.goto( AUTHOR, { waitUntil: 'networkidle' } );
		const texts = await state( page );
		setSettings( { tpl_author_label: '', tpl_author_posts: '' } );
		check( '«Тексты шаблонов»: плашка и заголовок списка', 'Эксперт блога' === texts.label && 'Публикации' === texts.listTitle, JSON.stringify( [ texts.label, texts.listTitle ] ) );

		// ===== Раскладка =====
		const layout = {};
		for ( const width of [ 1280, 768, 700, 641, 390, 360, 280 ] ) {
			await page.setViewportSize( { width, height: 900 } );
			await page.goto( AUTHOR, { waitUntil: 'networkidle' } );
			layout[ width ] = await page.evaluate( () => {
				const r = ( sel ) => document.querySelector( sel ).getBoundingClientRect();
				const photo = r( '.author-side__photo' );
				const main = r( '.author-main__name' );
				const items = [ ...document.querySelectorAll( '.author-social' ) ].map( ( a ) => a.getBoundingClientRect() );
				const parts = { name: '.author-main__name', label: '.author-main__label', photo: '.author-side__photo', role: '.author-main__role', social: '.author-side__social', about: '.author-main__about', topics: '.author-main__topics', stats: '.author-stats' };
				return {
					photo: Math.round( photo.width ),
					square: Math.round( photo.width ) === Math.round( photo.height ),
					content: Math.round( r( '.author-hero__inner' ).width ),
					// Текст справа от фото и начинается на его уровне (без пустого места рядом с фото).
					beside: main.left > photo.right && Math.abs( r( '.author-main__label' ).top - photo.top ) < 2,
					textWidth: Math.round( r( '.author-main__about' ).width ),
					order: Object.entries( parts ).sort( ( a, b ) => r( a[ 1 ] ).top - r( b[ 1 ] ).top ).map( ( [ k ] ) => k ).join( ' ' ),
					socialCols: new Set( items.map( ( i ) => Math.round( i.left ) ) ).size,
					socialRows: new Set( items.map( ( i ) => Math.round( i.top ) ) ).size,
					cols: new Set( [ ...document.querySelectorAll( '.author-posts .post-cards__item' ) ].map( ( li ) => Math.round( li.getBoundingClientRect().left ) ) ).size,
					// Середина элемента относительно середины колонки (0 — по центру).
					center: [ '.author-side__photo', '.author-main__role', '.author-stats__item:first-child dd', '.author-stats' ].map( ( sel ) => {
						const box = r( '.author-hero__inner' );
						const el = r( sel );
						return Math.round( ( el.left + el.right ) / 2 - ( box.left + box.right ) / 2 );
					} ),
					// На компьютере должность и цифры — по левому краю колонки текста (как имя).
					leftEdge: [ Math.round( r( '.author-main__role' ).left - main.left ), Math.round( r( '.author-stats__item' ).left - main.left ) ],
					statsCenter: ( () => {
						const items = [ ...document.querySelectorAll( '.author-stats__item' ) ].map( ( i ) => i.getBoundingClientRect() );
						const box = r( '.author-hero__inner' );
						return Math.round( ( items[ 0 ].left + items[ items.length - 1 ].right ) / 2 - ( box.left + box.right ) / 2 );
					} )(),
				};
			} );
		}
		check( 'Правка заказчика: на телефоне фото, должность под ним и цифры «статей в блоге» / «лет в SEO» — по центру; на компьютере — как в макете, по левому краю',
			[ 390, 360 ].every( ( w ) => Math.abs( layout[ w ].center[ 0 ] ) <= 1 && Math.abs( layout[ w ].center[ 1 ] ) <= 1 && Math.abs( layout[ w ].statsCenter ) <= 1 ) &&
				JSON.stringify( layout[ 1280 ].leftEdge ) === '[0,0]' && JSON.stringify( layout[ 768 ].leftEdge ) === '[0,0]',
			JSON.stringify( [ layout[ 390 ].center, layout[ 390 ].statsCenter, layout[ 360 ].center, layout[ 360 ].statsCenter, layout[ 1280 ].leftEdge, layout[ 768 ].leftEdge ] ) );
		const PHONE = 'name label photo role social about topics stats';
		check( '1280 px: фото 360 px слева, текст справа; соцсети в 2 колонки; карточки по 3 в ряд',
			360 === layout[ 1280 ].photo && layout[ 1280 ].square && layout[ 1280 ].beside && 2 === layout[ 1280 ].socialCols && 3 === layout[ 1280 ].cols,
			JSON.stringify( layout[ 1280 ] ) );
		check( '768 px: фото слева (30 % ширины), текст справа; карточки по 2 в ряд', layout[ 768 ].beside && 230 === layout[ 768 ].photo && 2 === layout[ 768 ].cols, JSON.stringify( layout[ 768 ] ) );
		check( 'Правка заказчика: планшет 641–710 px — текст справа от фото, не уходит вниз (нет пустого места рядом с фото)',
			layout[ 700 ].beside && layout[ 641 ].beside && layout[ 641 ].textWidth >= 360,
			JSON.stringify( [ layout[ 700 ], layout[ 641 ] ] ) );
		check( 'Правка заказчика: телефон 390 px — по порядку имя, «Автор блога», фото во всю ширину, должность, соцсети 2 × 2, текст, «Пишет о», цифры; карточки — одна колонка',
			PHONE === layout[ 390 ].order && layout[ 390 ].photo === layout[ 390 ].content && layout[ 390 ].square &&
				2 === layout[ 390 ].socialCols && 2 === layout[ 390 ].socialRows && 1 === layout[ 390 ].cols,
			JSON.stringify( layout[ 390 ] ) );
		check( '360 px: тот же порядок, фото во всю ширину, соцсети 2 × 2; 280 px: соцсети в одну колонку',
			PHONE === layout[ 360 ].order && layout[ 360 ].photo === layout[ 360 ].content && 2 === layout[ 360 ].socialCols &&
				PHONE === layout[ 280 ].order && 1 === layout[ 280 ].socialCols,
			JSON.stringify( [ layout[ 360 ], layout[ 280 ] ] ) );

		// ===== Сверка с макетом =====
		// В демо — сети из согласованного списка (в макете ВКонтакте и TikTok), теги — строчными, другие
		// цифры, даты, комментарии и рубрика «Как читать отчёт…», одна страница (в макете 3): при сверке —
		// как в макете, значки сетей и обложки скрыты.
		await page.goto( mockupUrl( MOCK ), { waitUntil: 'networkidle' } );
		const mock = await page.evaluate( () => {
			const text = ( el ) => ( el ? el.textContent.replace( /\s+/g, ' ' ).trim() : '' );
			return {
				socials: [ ...document.querySelectorAll( '.dc-social' ) ].map( ( a ) => text( a.lastChild ) ),
				topics: [ ...document.querySelectorAll( '.dc-tag' ) ].map( text ),
				stats: [ ...document.querySelectorAll( 'main dl dd' ) ].map( text ),
				role: text( document.querySelector( 'h1 + p' ) ),
				cards: [ ...document.querySelectorAll( '.dc-grid3 > li' ) ].map( ( li ) => ( {
					rubric: text( li.querySelector( 'a > div > span' ) ),
					date: text( li.querySelector( 'time' ) ),
					stats: [ ...li.querySelectorAll( 'time ~ span' ) ].map( text ),
				} ) ),
			};
		} );
		const last = `const nodes = [ ...el.childNodes ].filter( ( n ) => 3 === n.nodeType && n.textContent.trim() ); nodes[ nodes.length - 1 ].textContent = value;`;
		const fixHero = ( p ) => p.evaluate( ( [ m, fn ] ) => {
			const setLast = new Function( 'el', 'value', fn ); // eslint-disable-line no-new-func
			const style = document.createElement( 'style' );
			style.textContent = '.author-social__icon svg { visibility: hidden; }';
			document.head.append( style );
			document.querySelectorAll( '.author-social' ).forEach( ( a, i ) => setLast( a, m.socials[ i ] ) );
			document.querySelectorAll( '.author-topic' ).forEach( ( el, i ) => ( el.textContent = m.topics[ i ] ) );
			document.querySelectorAll( '.author-stats__value' ).forEach( ( el, i ) => ( el.textContent = m.stats[ i ] ) );
			document.querySelector( '.author-main__role' ).textContent = m.role;
		}, [ mock, last ] );
		const fixList = ( p ) => p.evaluate( ( [ m, fn ] ) => {
			const setLast = new Function( 'el', 'value', fn ); // eslint-disable-line no-new-func
			const style = document.createElement( 'style' );
			style.textContent = '.post-card__img { visibility: hidden; }';
			document.head.append( style );
			document.querySelector( '.author-posts .post-list__page' ).textContent = 'Страница 1 из 3';
			document.querySelectorAll( '.author-posts .post-card' ).forEach( ( card, i ) => {
				card.querySelector( '.post-rubric' ).textContent = m.cards[ i ].rubric;
				card.querySelector( 'time' ).textContent = m.cards[ i ].date;
				card.querySelectorAll( '.post-stat' ).forEach( ( el, j ) => setLast( el, m.cards[ i ].stats[ j ] ) );
			} );
		}, [ mock, last ] );
		for ( const width of [ 1280, 768, 390 ] ) {
			await compare( page, {
				name: 'hero', width, theme: '.author-hero', mock: 'main > section',
				before: fixHero,
				mockBefore: ( p ) => p.addStyleTag( { content: '.dc-social > span { color: transparent !important; }' } ),
			} );
			await compare( page, {
				name: 'list', width, theme: '.author-posts', mock: 'section[aria-labelledby="author-posts-title"]',
				before: fixList,
				mockBefore: ( p ) => p.addStyleTag( { content: 'section[aria-labelledby="author-posts-title"] img { visibility: hidden; } nav.dc-pg { display: none !important; }' } ),
			} );
		}

		// ===== Ширины, доступность, консоль =====
		const overflow = [];
		for ( const w of [ 1440, 1280, 1024, 768, 600, 390, 320, 280 ] ) {
			await page.setViewportSize( { width: w, height: 800 } );
			await page.goto( AUTHOR, { waitUntil: 'networkidle' } );
			if ( await page.evaluate( () => document.documentElement.scrollWidth > window.innerWidth ) ) {
				overflow.push( w );
			}
		}
		check( 'Ширины 1440–280: без прокрутки вбок', 0 === overflow.length, overflow.join( ', ' ) );
		for ( const width of [ 1280, 390 ] ) {
			await page.setViewportSize( { width, height: 900 } );
			await page.goto( AUTHOR, { waitUntil: 'networkidle' } );
			await page.addScriptTag( { path: require.resolve( 'axe-core' ) } );
			const axe = await page.evaluate( async () => ( await window.axe.run( document, { resultTypes: [ 'violations' ] } ) ).violations.filter( ( v ) => [ 'critical', 'serious' ].includes( v.impact ) ).map( ( v ) => `${ v.id }: ${ v.nodes.map( ( n ) => n.target.join( ' ' ) ).slice( 0, 3 ).join( ', ' ) }` ) );
			check( `axe, ${ width }px: нет нарушений critical/serious`, 0 === axe.length, axe.join( ' | ' ) );
		}
		await page.setViewportSize( { width: 1280, height: 900 } );
		await page.goto( AUTHOR, { waitUntil: 'networkidle' } );
		await page.locator( '.author-hero' ).screenshot( { path: path.join( OUT, 'author-page-1280.png' ) } );
		check( 'Консоль браузера без ошибок', 0 === errors.length, errors.slice( 0, 3 ).join( ' | ' ) );
	} finally {
		if ( temp.posts.length || temp.users.length ) {
			wp( 'eval', `foreach ( array( ${ temp.posts.join( ',' ) } ) as $id ) { wp_delete_post( $id, true ); } require_once ABSPATH . 'wp-admin/includes/user.php'; foreach ( array( ${ temp.users.join( ',' ) } ) as $u ) { wp_delete_user( $u ); }` );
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
