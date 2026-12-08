/**
 * Сжатые стили (шаг 7.2; ТЗ, раздел 15: общий CSS — не больше ~40 КБ без сжатия).
 *
 * Проверяет:
 * - сжатые копии *.min.css свежие — совпадают со сжатием исходников (wp-theme/bin/build-css.js);
 * - на сайте (без SCRIPT_DEBUG) подключаются сжатые копии: общий main.min.css не больше 40 КБ,
 *   стили блоков — тоже сжатые; при SCRIPT_DEBUG — исходники;
 * - со сжатыми стилями страницы оформлены так же, как с исходниками: у каждого элемента и его
 *   ::before / ::after все вычисленные свойства совпадают — на всех основных типах страниц и
 *   «Все блоки» на 1280 и 390 px.
 *
 * На время теста в mu-plugins стенда копируется fixtures/trust-test-min.php: cookie trust_min
 * выбирает сжатые стили или исходники.
 *
 * Запуск: node wp-theme/tests/min.js (стенд с демо-контентом).
 *
 * @package Trust
 */

const fs = require( 'fs' );
const path = require( 'path' );
const { execFileSync } = require( 'child_process' );
const { launch, URL, DEV_DIR, check, finish, clearLog, checkLog, login, wp } = require( './lib' );

const MU = path.join( DEV_DIR, 'wordpress/wp-content/mu-plugins' );
const FIXTURE = 'trust-test-min.php';
const BUILD = path.join( __dirname, '..', 'bin', 'build-css.js' );

( async () => {
	clearLog();
	// Свежесть сжатых копий.
	let fresh = true;
	let note = '';
	try {
		note = execFileSync( process.execPath, [ BUILD, '--check' ], { encoding: 'utf8' } ).trim();
	} catch ( e ) {
		fresh = false;
		note = `${ e.stdout || '' }`.trim();
	}
	check( 'Сжатые копии стилей свежие (node wp-theme/bin/build-css.js --check)', fresh, note );
	const mainMin = fs.statSync( path.join( __dirname, '..', 'trust', 'assets/css/main.min.css' ) ).size;
	check( `Общий CSS (main.min.css) не больше 40 КБ: ${ ( mainMin / 1024 ).toFixed( 1 ) } КБ`, mainMin <= 40 * 1024 );

	fs.copyFileSync( path.join( __dirname, 'fixtures', FIXTURE ), path.join( MU, FIXTURE ) );
	const hidden = wp( 'eval', "$p = get_posts( array( 'post_type' => 'post', 'name' => 'vse-bloki', 'post_status' => 'private', 'numberposts' => 1 ) )[0]; $p->post_status = 'publish'; echo get_permalink( $p );" ).trim();
	const caseUrl = wp( 'eval', "echo get_permalink( get_page_by_path( 'novyy-sayt-i-seo-dlya-kompanii-po-remontu-kvartir', OBJECT, 'case' ) );" ).trim();
	const pages = [ '/', '/seo/audit/', '/blog/', '/blog/robots-txt-proverka/', '/blog/rubrika/seo/', '/blog/teg/robots-txt/', '/portfolio/', caseUrl.replace( URL, '' ), '/seo/voprosy/', '/o-kompanii/', '/komanda/', '/otzyvy/', '/karera/', '/kontakty/', '/politika-cookie/', '/net-takoy-stranicy/', hidden.replace( URL, '' ) ];
	const browser = await launch();
	try {
		// Какие файлы подключаются в каждом режиме.
		const assets = {};
		for ( const min of [ '0', '1' ] ) {
			const ctx = await browser.newContext();
			await ctx.addCookies( [ { name: 'trust_min', value: min, url: URL } ] );
			const page = await ctx.newPage();
			await page.goto( `${ URL }/seo/audit/`, { waitUntil: 'load' } );
			assets[ min ] = await page.evaluate( () => ( {
				links: [ ...document.querySelectorAll( 'link[rel=stylesheet]' ) ].map( ( l ) => l.href ).filter( ( h ) => h.includes( '/themes/trust/' ) ),
				inline: [ ...document.querySelectorAll( 'style[id^="trust-"]' ) ].map( ( s ) => s.textContent ),
			} ) );
			await ctx.close();
		}
		// У встроенных стилей WordPress дописывает служебный комментарий /*# sourceURL=… */.
		const body = ( t ) => t.replace( /\/\*# sourceURL=[^*]*\*\//g, '' );
		const allMin = ( a ) => a.links.length && a.links.every( ( h ) => /\.min\.css/.test( h ) ) && a.inline.every( ( t ) => ! /\/\*|\n\t/.test( body( t ) ) );
		check( 'Без SCRIPT_DEBUG — сжатые копии: общие файлы *.min.css, стили блоков без комментариев и отступов', allMin( assets[ 1 ] ), assets[ 1 ].links.join( ' ' ) );
		check( 'При SCRIPT_DEBUG — исходники', assets[ 0 ].links.every( ( h ) => ! /\.min\.css/.test( h ) ) && assets[ 0 ].inline.some( ( t ) => /\/\*/.test( t ) ) );

		// Вычисленные стили каждого элемента (и ::before / ::after) в обоих режимах. Свойства, которые
		// браузер выдаёт в пикселях от размеров содержимого (ширина, высота, точка трансформации),
		// не сравниваются: размеры зависят от загруженных картинок и счётчиков, а не от стилей.
		const SKIP = [ 'width', 'height', 'inline-size', 'block-size', 'perspective-origin', 'transform-origin', 'top', 'right', 'bottom', 'left', 'inset-block-start', 'inset-block-end', 'inset-inline-start', 'inset-inline-end', 'x', 'y', 'r', 'rx', 'ry', 'cx', 'cy', 'd' ];
		const styles = async ( min, width, p ) => {
			const ctx = await browser.newContext( { viewport: { width, height: 900 } } );
			const page = await ctx.newPage();
			await login( page );
			await ctx.addCookies( [ { name: 'trust_min', value: min, url: URL } ] );
			await page.goto( URL + p, { waitUntil: 'load' } );
			// Переходы и анимации — в конечном состоянии: иначе сравниваются промежуточные значения.
			await page.addStyleTag( { content: '*,*::before,*::after{transition:none!important;animation:none!important}' } );
			await page.waitForTimeout( 50 );
			const out = await page.evaluate( ( skip ) => {
				const list = [];
				const one = ( cs ) => {
					const v = [];
					for ( let i = 0; i < cs.length; i++ ) {
						const name = cs[ i ];
						// Переменные (--…) не сравниваются: их значение — текст как в файле (в сжатом без пробелов
						// после запятых), а действие видно по самим свойствам.
						if ( ! skip.includes( name ) && ! name.startsWith( '--' ) ) {
							v.push( `${ name }:${ cs.getPropertyValue( name ) }` );
						}
					}
					return v.join( ';' );
				};
				document.querySelectorAll( 'body *' ).forEach( ( el ) => {
					if ( el.closest( '#wpadminbar' ) ) {
						return;
					}
					const sig = el.tagName.toLowerCase() + ( el.className && 'string' === typeof el.className ? '.' + el.className.trim().split( /\s+/ ).slice( 0, 2 ).join( '.' ) : '' );
					list.push( [ sig, one( getComputedStyle( el ) ), one( getComputedStyle( el, '::before' ) ), one( getComputedStyle( el, '::after' ) ) ] );
				} );
				return list;
			}, SKIP );
			await ctx.close();
			return out;
		};
		const diffs = [];
		let elements = 0;
		for ( const p of pages ) {
			for ( const width of [ 1280, 390 ] ) {
				const a = await styles( '0', width, p );
				const b = await styles( '1', width, p );
				elements += a.length;
				if ( a.length !== b.length ) {
					diffs.push( `${ p } ${ width }: элементов ${ a.length } / ${ b.length }` );
					continue;
				}
				const i = a.findIndex( ( row, k ) => row.join( '|' ) !== b[ k ].join( '|' ) );
				if ( i >= 0 ) {
					const pa = a[ i ].slice( 1 ).join( ';' ).split( ';' );
					const pb = b[ i ].slice( 1 ).join( ';' ).split( ';' );
					const j = pa.findIndex( ( v, k ) => v !== pb[ k ] );
					diffs.push( `${ p } ${ width }: ${ a[ i ][ 0 ] } — ${ pa[ j ] } / ${ pb[ j ] }` );
				}
			}
		}
		check( `Со сжатыми стилями у всех элементов те же вычисленные стили (${ pages.length } страниц × 1280 и 390 px, ${ elements } элементов)`, 0 === diffs.length, diffs.slice( 0, 6 ).join( '; ' ) );
	} finally {
		await browser.close();
		fs.rmSync( path.join( MU, FIXTURE ), { force: true } );
	}
	checkLog();
	finish();
} )().catch( ( e ) => {
	console.error( e );
	fs.rmSync( path.join( MU, FIXTURE ), { force: true } );
	process.exit( 1 );
} );
