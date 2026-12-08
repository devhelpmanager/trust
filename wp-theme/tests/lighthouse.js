/**
 * Lighthouse, мобильный профиль (шаг 7.2; ТЗ, раздел 15 и 18.1, п. 9): главная, услуга, статья,
 * портфолио, кейс на демо-контенте.
 *
 * Порог ТЗ: Performance ≥ 90, LCP < 2,5 с, CLS < 0,1, INP < 200 мс. INP измеряется только у живых
 * посетителей; в лабораторном замере его заменяет TBT (общее время блокировки) — тоже < 200 мс.
 * Accessibility, Best Practices и SEO печатаются для сведения.
 *
 * На время замера на стенде выключается SCRIPT_DEBUG — тема и ядро отдают сжатые файлы, как на
 * рабочем сервере; в конце прежнее значение возвращается. Отчёты Lighthouse (HTML) —
 * tests/output/lighthouse/. Стенд — встроенный сервер PHP без кеша (один поток): время ответа
 * сервера хуже, чем на настоящем сервере, поэтому замер строже.
 *
 * Запуск: node wp-theme/tests/lighthouse.js [часть адреса …]
 *
 * @package Trust
 */

const fs = require( 'fs' );
const path = require( 'path' );
const { URL, OUT, check, finish, clearLog, checkLog, wp } = require( './lib' );

const CHROME = process.env.CHROME_PATH || '/opt/pw-browsers/chromium-1243/chrome-linux64/chrome';
const DIR = path.join( OUT, 'lighthouse' );

( async () => {
	clearLog();
	const { default: lighthouse } = await import( 'lighthouse' );
	const chromeLauncher = await import( 'chrome-launcher' );
	const caseUrl = wp( 'eval', "echo get_permalink( get_page_by_path( 'novyy-sayt-i-seo-dlya-kompanii-po-remontu-kvartir', OBJECT, 'case' ) );" ).trim();
	const all = [ [ 'Главная', '/' ], [ 'Услуга', '/seo/audit/' ], [ 'Статья', '/blog/robots-txt-proverka/' ], [ 'Портфолио', '/portfolio/' ], [ 'Кейс', caseUrl.replace( URL, '' ) ] ];
	const filter = process.argv.slice( 2 );
	const pages = all.filter( ( [ , p ] ) => ! filter.length || filter.some( ( f ) => p.includes( f ) ) );
	fs.mkdirSync( DIR, { recursive: true } );

	let debug = '';
	try {
		debug = wp( 'config', 'get', 'SCRIPT_DEBUG' ).trim();
	} catch ( e ) {}
	wp( 'config', 'set', 'SCRIPT_DEBUG', 'false', '--raw', '--type=constant' );
	const chrome = await chromeLauncher.launch( { chromePath: CHROME, chromeFlags: [ '--headless=new', '--no-sandbox', '--disable-gpu' ] } );
	const rows = [];
	try {
		for ( const [ name, p ] of pages ) {
			// Прогрев: первый запрос после переключения собирает кеши WordPress.
			await fetch( URL + p ).then( ( r ) => r.text() );
			const result = await lighthouse( URL + p, { port: chrome.port, output: 'html', logLevel: 'error', onlyCategories: [ 'performance', 'accessibility', 'best-practices', 'seo' ] } );
			const lhr = result.lhr;
			const score = ( c ) => Math.round( ( lhr.categories[ c ]?.score || 0 ) * 100 );
			const metric = ( id ) => lhr.audits[ id ]?.numericValue;
			const row = {
				name,
				p,
				perf: score( 'performance' ),
				a11y: score( 'accessibility' ),
				bp: score( 'best-practices' ),
				seo: score( 'seo' ),
				lcp: metric( 'largest-contentful-paint' ),
				cls: metric( 'cumulative-layout-shift' ),
				tbt: metric( 'total-blocking-time' ),
				fcp: metric( 'first-contentful-paint' ),
			};
			rows.push( row );
			fs.writeFileSync( path.join( DIR, `${ p.replace( /[^a-z0-9]+/gi, '_' ) || 'home' }.html` ), result.report );
			console.log( `  ${ name.padEnd( 10 ) } Performance ${ row.perf }, LCP ${ ( row.lcp / 1000 ).toFixed( 2 ) } с, CLS ${ row.cls.toFixed( 3 ) }, TBT ${ Math.round( row.tbt ) } мс, FCP ${ ( row.fcp / 1000 ).toFixed( 2 ) } с · Accessibility ${ row.a11y }, Best Practices ${ row.bp }, SEO ${ row.seo }` );
		}
	} finally {
		await chrome.kill();
		if ( '' !== debug ) {
			wp( 'config', 'set', 'SCRIPT_DEBUG', debug ? 'true' : 'false', '--raw', '--type=constant' );
		}
	}
	for ( const r of rows ) {
		check( `${ r.name } (${ r.p }): Performance ≥ 90, LCP < 2,5 с, CLS < 0,1, TBT < 200 мс`, r.perf >= 90 && r.lcp < 2500 && r.cls < 0.1 && r.tbt < 200, `Performance ${ r.perf }, LCP ${ Math.round( r.lcp ) } мс, CLS ${ r.cls.toFixed( 3 ) }, TBT ${ Math.round( r.tbt ) } мс` );
	}
	checkLog();
	finish();
} )().catch( ( e ) => {
	console.error( e );
	process.exit( 1 );
} );
