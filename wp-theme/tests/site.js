/**
 * Обход всего сайта (шаг 7.1; ТЗ, раздел 18.1, п. 5–7): каждая страница из карт сайта и служебные
 * (главная, вторые страницы списков, поиск, 404, теги ниже порога).
 *
 * На каждой странице:
 * - SEO: ответ 200 (404 — у несуществующего адреса), ровно один H1 (у записей и страниц — как в
 *   поле «H1» / Trust\Seo::h1()), title, description, canonical на себя, OG (title, url, type);
 *   страницы из карт сайта не закрыты от индексации (noindex), поиск, 404 и теги ниже порога —
 *   закрыты; у всех <img> есть alt (пустой — только у украшений);
 * - микроразметка: каждый JSON-LD разбирается, нет двух узлов с одним @id, FAQPage — ровно
 *   видимые вопросы блоков «Вопрос-ответ», BreadcrumbList — ровно видимые крошки;
 * - доступность: axe-core без нарушений critical и serious на 1280 и 390 px;
 * - консоль браузера без ошибок; журнал PHP пуст.
 *
 * Запуск: node wp-theme/tests/site.js (стенд с демо-контентом).
 *
 * @package Trust
 */

const { launch, URL, check, finish, clearLog, checkLog, collectConsoleErrors, wp } = require( './lib' );

/** Адреса из карт сайта (индекс → карты по типам). */
async function sitemapUrls() {
	const text = async ( url ) => {
		const res = await fetch( url );
		return res.ok ? res.text() : '';
	};
	const locs = ( xml ) => [ ...xml.matchAll( /<loc>([^<]+)<\/loc>/g ) ].map( ( m ) => m[ 1 ].trim() );
	const out = [];
	for ( const map of locs( await text( `${ URL }/wp-sitemap.xml` ) ) ) {
		out.push( ...locs( await text( map ) ) );
	}
	return [ ...new Set( out ) ];
}

/** Что видно на странице и что в <head>. */
function inspect( page ) {
	return page.evaluate( () => {
		const meta = ( sel ) => ( document.querySelector( sel ) || {} ).content || '';
		const graphs = [];
		const bad = [];
		document.querySelectorAll( 'script[type="application/ld+json"]' ).forEach( ( s ) => {
			try {
				graphs.push( JSON.parse( s.textContent ) );
			} catch ( e ) {
				bad.push( s.textContent.slice( 0, 80 ) );
			}
		} );
		// Узлы графа: полные описания (с @type) — по @id.
		const nodes = [];
		const walk = ( v ) => {
			if ( Array.isArray( v ) ) {
				v.forEach( walk );
			} else if ( v && 'object' === typeof v ) {
				if ( v[ '@id' ] && v[ '@type' ] ) {
					nodes.push( v );
				}
				Object.values( v ).forEach( walk );
			}
		};
		graphs.forEach( walk );
		const ids = nodes.map( ( n ) => n[ '@id' ] );
		const dupIds = [ ...new Set( ids.filter( ( id, i ) => ids.indexOf( id ) !== i ) ) ];
		const typed = ( t ) => nodes.filter( ( n ) => [].concat( n[ '@type' ] ).includes( t ) );
		const faq = typed( 'FAQPage' )[ 0 ];
		const crumbs = typed( 'BreadcrumbList' )[ 0 ];
		const visibleFaq = [ ...document.querySelectorAll( '.b-faq__toggle' ) ].map( ( b ) => ( b.querySelector( '.b-faq__label > span:not(.b-faq__num)' )?.textContent || '' ).trim() );
		const visibleCrumbs = [ ...document.querySelectorAll( 'nav.breadcrumbs .breadcrumbs__item' ) ].map( ( li ) => li.textContent.trim() );
		const imgs = [ ...document.querySelectorAll( 'img' ) ];
		return {
			h1: [ ...document.querySelectorAll( 'h1' ) ].map( ( h ) => h.textContent.replace( /\s+/g, ' ' ).trim() ),
			title: document.title,
			description: meta( 'meta[name="description"]' ),
			robots: meta( 'meta[name="robots"]' ),
			canonical: ( document.querySelector( 'link[rel="canonical"]' ) || {} ).href || '',
			og: { title: meta( 'meta[property="og:title"]' ), url: meta( 'meta[property="og:url"]' ), type: meta( 'meta[property="og:type"]' ) },
			badJson: bad,
			dupIds,
			faq: faq ? ( faq.mainEntity || [] ).map( ( q ) => q.name ) : null,
			visibleFaq,
			crumbs: crumbs ? ( crumbs.itemListElement || [] ).map( ( i ) => i.name ) : null,
			visibleCrumbs,
			noAlt: imgs.filter( ( i ) => ! i.hasAttribute( 'alt' ) ).map( ( i ) => i.currentSrc || i.src ),
			emptyAlt: imgs.filter( ( i ) => '' === i.getAttribute( 'alt' ) && ! i.closest( '[aria-hidden="true"]' ) && 'presentation' !== i.getAttribute( 'role' ) ).map( ( i ) => ( i.className || i.parentElement.className || '' ).toString().slice( 0, 40 ) ),
		};
	} );
}

/** Нарушения axe critical/serious: правило × элемент. */
async function axe( page ) {
	await page.addScriptTag( { path: require.resolve( 'axe-core' ) } );
	return page.evaluate( async () => {
		const r = await window.axe.run( document, { resultTypes: [ 'violations' ] } );
		return r.violations.filter( ( v ) => [ 'critical', 'serious' ].includes( v.impact ) ).map( ( v ) => `${ v.id }: ${ v.nodes.slice( 0, 2 ).map( ( n ) => n.target.join( ' ' ) ).join( ', ' ) }` );
	} );
}

( async () => {
	clearLog();
	const inMap = await sitemapUrls();
	check( 'Карта сайта: есть адреса записей, страниц, вопросов, кейсов, сотрудников, рубрик и тегов', inMap.length >= 80, String( inMap.length ) );

	// Ожидаемый H1 записей и страниц, теги ниже порога (их нет в карте сайта).
	const meta = JSON.parse( wp( 'eval', `
		$h1 = array();
		foreach ( get_posts( array( 'post_type' => array( 'page', 'post', 'question', 'case', 'team' ), 'post_status' => 'publish', 'posts_per_page' => -1, 'has_password' => false ) ) as $p ) {
			$h1[ get_permalink( $p ) ] = Trust\\Seo::h1( $p );
		}
		$tags = array_map( static fn( $t ) => get_term_link( $t ), get_terms( array( 'taxonomy' => 'post_tag', 'hide_empty' => false ) ) );
		echo wp_json_encode( array( 'h1' => $h1, 'tags' => $tags, 'front' => home_url( '/' ) ) );
	` ) );
	const thinTags = meta.tags.filter( ( t ) => ! inMap.includes( t ) );
	const extra = [
		[ `${ URL }/`, 200, true ],
		[ `${ URL }/seo/voprosy/page/2/`, 200, true ],
		[ `${ URL }/?s=seo`, 200, false ],
		[ `${ URL }/net-takoy-stranicy-7-1/`, 404, false ],
		...thinTags.map( ( t ) => [ t, 200, false ] ),
	];
	const urls = [ ...inMap.map( ( u ) => [ u, 200, true ] ), ...extra.filter( ( [ u ] ) => ! inMap.includes( u ) ) ];

	const browser = await launch();
	const page = await browser.newPage( { viewport: { width: 1280, height: 900 } } );
	const errors = collectConsoleErrors( page );
	// Внешние сервисы (видео, карты) — пустой ответ: проверяется сайт, а не сеть.
	await page.route( ( u ) => ! u.href.startsWith( URL ), ( route ) => route.fulfill( { status: 200, body: '' } ) );

	const problems = { status: [], h1: [], head: [], robots: [], canonical: [], og: [], alt: [], json: [], ids: [], faq: [], crumbs: [], axe1280: [], axe390: [], console: [] };
	const emptyAlt = new Set();
	for ( const [ url, status, indexable ] of urls ) {
		await page.setViewportSize( { width: 1280, height: 900 } );
		const before = errors.length;
		const res = await page.goto( url, { waitUntil: 'load' } );
		await page.waitForLoadState( 'networkidle' ).catch( () => {} );
		const short = url.replace( URL, '' ) || '/';
		if ( res.status() !== status ) {
			problems.status.push( `${ short }: ${ res.status() }` );
		}
		const s = await inspect( page );
		const expected = meta.h1[ url ];
		if ( 1 !== s.h1.length || ! s.h1[ 0 ] || ( expected && s.h1[ 0 ] !== expected.replace( /\s+/g, ' ' ).trim() ) ) {
			problems.h1.push( `${ short }: ${ JSON.stringify( s.h1 ) }${ expected ? ` ≠ «${ expected }»` : '' }` );
		}
		if ( ! s.title.trim() || ( indexable && ! s.description.trim() ) ) {
			problems.head.push( `${ short }: title «${ s.title }», description ${ s.description ? 'есть' : 'нет' }` );
		}
		const noindex = /noindex/.test( s.robots );
		if ( noindex === indexable ) {
			problems.robots.push( `${ short }: robots «${ s.robots }»` );
		}
		if ( indexable && s.canonical !== url ) {
			problems.canonical.push( `${ short }: ${ s.canonical }` );
		}
		if ( indexable && ( ! s.og.title || ! s.og.type || s.og.url !== s.canonical ) ) {
			problems.og.push( `${ short }: ${ JSON.stringify( s.og ) }` );
		}
		if ( s.noAlt.length ) {
			problems.alt.push( `${ short }: ${ s.noAlt.slice( 0, 2 ).join( ', ' ) }` );
		}
		s.emptyAlt.forEach( ( c ) => emptyAlt.add( c ) );
		if ( s.badJson.length ) {
			problems.json.push( `${ short }: ${ s.badJson[ 0 ] }` );
		}
		if ( s.dupIds.length ) {
			problems.ids.push( `${ short }: ${ s.dupIds.join( ', ' ) }` );
		}
		if ( ( s.faq || s.visibleFaq.length ) && JSON.stringify( s.faq || [] ) !== JSON.stringify( s.visibleFaq ) ) {
			problems.faq.push( `${ short }: ${ JSON.stringify( s.faq ) } ≠ ${ JSON.stringify( s.visibleFaq ) }` );
		}
		if ( s.visibleCrumbs.length && JSON.stringify( s.crumbs ) !== JSON.stringify( s.visibleCrumbs ) ) {
			problems.crumbs.push( `${ short }: ${ JSON.stringify( s.crumbs ) } ≠ ${ JSON.stringify( s.visibleCrumbs ) }` );
		}
		const a1 = await axe( page );
		if ( a1.length ) {
			problems.axe1280.push( `${ short }: ${ a1.join( '; ' ) }` );
		}
		await page.setViewportSize( { width: 390, height: 844 } );
		await page.waitForTimeout( 150 );
		const a2 = await axe( page );
		if ( a2.length ) {
			problems.axe390.push( `${ short }: ${ a2.join( '; ' ) }` );
		}
		// У несуществующего адреса ответ 404 — ожидаемая запись в консоли.
		const fresh = errors.slice( before ).filter( ( e ) => 404 !== status || ! /status of 404/.test( e ) );
		if ( fresh.length ) {
			problems.console.push( `${ short }: ${ fresh.join( ' | ' ).slice( 0, 200 ) }` );
		}
	}
	const n = urls.length;
	const show = ( list ) => list.slice( 0, 6 ).join( ' || ' );
	check( `Ответы сервера: ${ n } адресов — 200, несуществующий — 404`, 0 === problems.status.length, show( problems.status ) );
	check( 'На каждой странице ровно один H1; у записей и страниц — как в поле «H1»', 0 === problems.h1.length, show( problems.h1 ) );
	check( 'title у всех страниц, description — у всех открытых для поиска', 0 === problems.head.length, show( problems.head ) );
	check( 'Страницы из карт сайта открыты для поиска; поиск, 404 и теги ниже порога — noindex', 0 === problems.robots.length, show( problems.robots ) );
	check( 'canonical — на саму страницу', 0 === problems.canonical.length, show( problems.canonical ) );
	check( 'OG: og:title, og:type, og:url = canonical', 0 === problems.og.length, show( problems.og ) );
	check( 'У всех <img> есть alt', 0 === problems.alt.length, show( problems.alt ) );
	check( 'JSON-LD разбирается на всех страницах', 0 === problems.json.length, show( problems.json ) );
	check( 'В микроразметке нет двух узлов с одним @id', 0 === problems.ids.length, show( problems.ids ) );
	check( 'FAQPage — ровно видимые вопросы блоков «Вопрос-ответ» (и нет FAQPage без блока)', 0 === problems.faq.length, show( problems.faq ) );
	check( 'BreadcrumbList — ровно видимые крошки', 0 === problems.crumbs.length, show( problems.crumbs ) );
	check( 'axe: нет нарушений critical/serious на 1280 px', 0 === problems.axe1280.length, show( problems.axe1280 ) );
	check( 'axe: нет нарушений critical/serious на 390 px', 0 === problems.axe390.length, show( problems.axe390 ) );
	check( 'Консоль браузера без ошибок на всех страницах', 0 === problems.console.length, show( problems.console ) );
	console.log( `  Пустой alt (украшения, без aria-hidden): ${ [ ...emptyAlt ].join( ', ' ) || '—' }` );

	await browser.close();
	checkLog();
	finish();
} )().catch( ( e ) => {
	console.error( e );
	process.exit( 1 );
} );
