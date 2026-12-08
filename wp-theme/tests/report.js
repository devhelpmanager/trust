/**
 * Отчёт сверки с макетами «эталон / тема / разница» (шаг 7.1; ТЗ, раздел 18.1, п. 1).
 *
 * Источник — журнал output/compare.jsonl: его пишет каждая проверка «совпадение с макетом»
 * (lib.js, comparePng + check), полный прогон run-all.js начинает журнал заново. Отчёт:
 * output/report/index.html и картинки output/report/img/*.jpg (эталон, тема и разница в одну
 * полосу, уменьшенные; нужен ImageMagick convert). Согласованные отличия от макетов берутся из
 * lib.js (MOCKUP_TEXTS, MOCKUP_CSS — правки, которые вносятся в макет перед сравнением).
 *
 * Запуск: node wp-theme/tests/report.js (после node run-all.js).
 *
 * @package Trust
 */

const { execFileSync } = require( 'child_process' );
const fs = require( 'fs' );
const path = require( 'path' );

const OUT = path.join( __dirname, 'output' );
const LOG = path.join( OUT, 'compare.jsonl' );
const DIR = path.join( OUT, 'report' );
const LIMIT = 2;
const COL = 360;

const TITLES = {
	smoke: 'Основа темы', header: 'Шапка', 'header-mobile': 'Мобильное меню', footer: 'Подвал', callback: 'Окно «Связаться с нами»', cookie: 'Плашка cookie',
	faq: 'Вопрос-ответ', heroes: 'Первые экраны', 'heroes-pages': 'Первые экраны страниц', 'service-blocks': 'Блоки услуги', 'service-page': 'Страница услуги',
	'content-blocks': 'Блоки текста', 'form-blocks': 'Блоки с формами', 'list-blocks': 'Проекты, карусель, отзывы', calculator: 'Калькулятор', 'shared-blocks': 'Общие блоки',
	'about-blocks': 'О компании', 'team-blocks': 'Команда', 'reviews-blocks': 'Отзывы', 'career-blocks': 'Карьера', 'contacts-blocks': 'Контакты', documents: 'Документы',
	portfolio: 'Портфолио', 'case-blocks': 'Блоки кейса', 'answers-blocks': 'Вопросы SEO', blog: 'Блог', post: 'Статья', comments: 'Комментарии', rubric: 'Рубрика',
	tag: 'Тег', author: 'Сотрудник и автор', answer: 'Ответ', case: 'Кейс', notfound: 'Страница 404', search: 'Поиск', prose: 'Текст записей', places: 'Места блоков', visual: 'Сводная сверка',
};

// Переработаны по правкам заказчика — с макетами не сравниваются (проверены поведение и размеры).
const NOT_COMPARED = [
	[ '«Этапы работы»', 'seo-bloki/06-etapy-raboty.html', 'наведение на компьютере и компактный вид на телефоне (правка заказчика); снимки stages-<ширина>.png' ],
	[ '«Бриф — короткий»', 'seo-bloki/11b-brif-korotkiy.html', 'карточка «Расшарить доступ» внутри формы (правка заказчика)' ],
];

const esc = ( s ) => String( s ).replace( /[&<>"']/g, ( c ) => ( { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[ c ] ) );
const pct = ( n ) => `${ n.toFixed( 2 ).replace( '.', ',' ) } %`;
const plural = ( n, one, few, many ) => {
	const m10 = n % 10;
	const m100 = n % 100;
	return 1 === m10 && 11 !== m100 ? one : m10 >= 2 && m10 <= 4 && ( m100 < 12 || m100 > 14 ) ? few : many;
};

/** Согласованные правки макетов из lib.js: [ файл или «все макеты», пояснение ]. */
function approved() {
	const src = fs.readFileSync( path.join( __dirname, 'lib.js' ), 'utf8' ).split( '\n' );
	const out = [];
	let comment = [];
	let zone = '';
	for ( const line of src ) {
		if ( /^const MOCKUP_TEXTS = \[/.test( line ) ) {
			zone = 'texts';
			continue;
		}
		if ( /^const MOCKUP_CSS = \{/.test( line ) ) {
			zone = 'css';
			continue;
		}
		if ( zone && /^[\]}];?$/.test( line ) ) {
			zone = '';
			continue;
		}
		if ( ! zone ) {
			continue;
		}
		const c = line.match( /^\t\/\/ ?(.*)$/ );
		if ( c ) {
			comment.push( c[ 1 ] );
			continue;
		}
		if ( 'texts' === zone ) {
			const m = line.match( /^\t\[ '([^']*)', (?:'([^']*)'|NOTICE_TEXT)(?:, \[ ([^\]]*) \])? \],/ );
			if ( m ) {
				const files = m[ 3 ] ? m[ 3 ].replace( /'/g, '' ) : 'все макеты';
				const to = m[ 2 ] ?? 'новый текст оповещения';
				const short = ( s ) => ( s.length > 70 ? `${ s.slice( 0, 68 ) }…` : s );
				out.push( [ files, `${ comment.join( ' ' ).replace( /\.$/, '' ) || 'Текст' }: «${ short( m[ 1 ] ) }» → «${ short( to ) }».` ] );
				comment = [];
			}
		} else {
			const m = line.match( /^\t'([^']+)':/ );
			if ( m ) {
				out.push( [ m[ 1 ], comment.join( ' ' ) || 'Отступы и размеры, согласованные с заказчиком.' ] );
				comment = [];
			}
		}
	}
	return out;
}

/** Полоса «эталон | тема | разница» в JPEG; [ файл, ширина, высота ]. */
function strip( entry, i ) {
	const name = `${ String( i ).padStart( 3, '0' ) }.jpg`;
	const parts = [ entry.mockup, entry.theme, entry.diff ].filter( Boolean ).map( ( p ) => path.join( OUT, p ) ).filter( ( p ) => fs.existsSync( p ) );
	if ( ! parts.length ) {
		return null;
	}
	const args = [];
	parts.forEach( ( p ) => args.push( '(', p, '-resize', `${ COL }x`, '-bordercolor', 'white', '-border', '6x0', ')' ) );
	const file = path.join( DIR, 'img', name );
	execFileSync( 'convert', [ ...args, '-background', 'white', '-gravity', 'north', '+append', '-strip', '-quality', '68', file ] );
	const [ w, h ] = execFileSync( 'identify', [ '-format', '%w %h', file ], { encoding: 'utf8' } ).split( ' ' ).map( Number );
	return [ `img/${ name }`, w, h ];
}

( () => {
	if ( ! fs.existsSync( LOG ) ) {
		console.error( 'Нет output/compare.jsonl — сначала node run-all.js' );
		process.exit( 1 );
	}
	// Последняя запись каждой проверки (повторный запуск теста заменяет прежнюю).
	const byKey = new Map();
	fs.readFileSync( LOG, 'utf8' ).split( '\n' ).filter( Boolean ).forEach( ( l ) => {
		const e = JSON.parse( l );
		byKey.set( `${ e.test }|${ e.check }`, e );
	} );
	const entries = [ ...byKey.values() ];
	fs.rmSync( DIR, { recursive: true, force: true } );
	fs.mkdirSync( path.join( DIR, 'img' ), { recursive: true } );

	const groups = new Map();
	entries.forEach( ( e, i ) => {
		const test = e.test.replace( /\.js$/, '' );
		e.img = strip( e, i + 1 );
		e.label = e.check.replace( /:\s*совпадение.*$/, '' ).replace( /^Макет\s+/, '' );
		if ( ! groups.has( test ) ) {
			groups.set( test, [] );
		}
		groups.get( test ).push( e );
	} );
	const order = Object.keys( TITLES );
	const tests = [ ...groups.keys() ].sort( ( a, b ) => ( order.indexOf( a ) + 1 || 999 ) - ( order.indexOf( b ) + 1 || 999 ) );
	const total = entries.length;
	const passed = entries.filter( ( e ) => e.ok && e.percent <= LIMIT ).length;
	const sorted = entries.map( ( e ) => e.percent ).sort( ( a, b ) => a - b );
	const median = sorted.length ? sorted[ Math.floor( sorted.length / 2 ) ] : 0;
	const max = sorted.length ? sorted[ sorted.length - 1 ] : 0;
	const scale = Math.max( 3, Math.ceil( max ) );
	const date = new Date().toLocaleDateString( 'ru-RU', { day: 'numeric', month: 'long', year: 'numeric' } );
	const approvedList = approved();

	const rows = tests.map( ( t ) => {
		const list = groups.get( t );
		const dots = list.map( ( e ) => `<i class="dot${ e.percent > LIMIT ? ' bad' : '' }" style="left:${ Math.min( 100, ( e.percent / scale ) * 100 ).toFixed( 2 ) }%" title="${ esc( e.label ) } — ${ pct( e.percent ) }"></i>` ).join( '' );
		return `<a class="row" href="#t-${ t }"><span class="rname">${ esc( TITLES[ t ] || t ) }</span><span class="rcount">${ list.length }</span><span class="track">${ dots }</span></a>`;
	} ).join( '' );
	const ticks = Array.from( { length: scale + 1 }, ( _, i ) => `<span style="left:${ ( i / scale ) * 100 }%">${ i } %</span>` ).join( '' );

	const sections = tests.map( ( t ) => {
		const items = groups.get( t ).map( ( e ) => {
			const bad = ! e.ok || e.percent > LIMIT;
			const img = e.img ? `<div class="shot"><img loading="lazy" src="${ e.img[ 0 ] }" width="${ e.img[ 1 ] }" height="${ e.img[ 2 ] }" alt="${ esc( e.label ) }: эталон, тема и разница"></div>` : '<p class="muted">Снимков нет.</p>';
			const size = e.size ? ` · размеры разные: ${ esc( e.size ) }` : '';
			return `<article class="item${ bad ? ' is-bad' : '' }"><div class="ihead"><h3>${ esc( e.label ) }</h3><span class="val">${ pct( e.percent ) }${ size }</span></div>${ img }</article>`;
		} ).join( '' );
		return `<section class="band group" id="t-${ t }"><div class="wrap"><h2>${ esc( TITLES[ t ] || t ) } <span class="muted">· ${ groups.get( t ).length }</span></h2><p class="cols"><span>Эталон</span><span>Тема</span><span>Разница</span></p>${ items }</div></section>`;
	} ).join( '' );

	const approvedHtml = approvedList.map( ( [ file, text ] ) => `<li><b>${ esc( file ) }</b> — ${ esc( text ) }</li>` ).join( '' );
	const notHtml = NOT_COMPARED.map( ( [ name, file, why ] ) => `<li><b>${ esc( name ) }</b> (${ esc( file ) }) — ${ esc( why ) }</li>` ).join( '' );

	const html = `<title>Сверка с макетами</title>
<meta name="claude:viewport-fit-sides" content="cover">
<meta name="viewport" content="width=device-width, initial-scale=1">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Onest:wght@400;500;600;700&family=Unbounded:wght@500;600&display=swap" rel="stylesheet">
<style>
/* VOICE work: отчёт приёмки для заказчика
   IDEA страница темы Trust: тёмная карточка первого экрана и лавандовые секции
   PICTURE полосы по разделам: каждая сверка — точка на шкале 0–${ scale } %, линия порога 2 %
   COLOUR белый, индиго #1E1B4B, фиолетовый #6D28D9, лаванда #F3EEFF, красный только для превышения
   TYPE Unbounded 600 + Onest
   LAYOUT заголовок и цифры в тёмной карточке, под ней шкала на всю ширину; на телефоне одна колонка */
:root{color-scheme:light dark;--bg:light-dark(#ffffff,#110f24);--ink:light-dark(#0e0b14,#efeafc);--ink2:light-dark(#5a5566,#a9a3bd);--card:light-dark(#1e1b4b,#1e1b4b);--violet:light-dark(#6d28d9,#a78bfa);--lav:light-dark(#f3eeff,#1a1736);--line:light-dark(#e0d7f5,#2e2a52);--bad:light-dark(#d4261c,#ff6b5e)}
:root[data-theme=light]{color-scheme:light}:root[data-theme=dark]{color-scheme:dark}
*{box-sizing:border-box;min-width:0}
body{margin:0;background:var(--bg);color:var(--ink);font:16px/1.55 Onest,system-ui,sans-serif;overflow-x:clip}
.band{padding-block:clamp(24px,4vw,48px);padding-left:max(5vw,16px,env(safe-area-inset-left,0px));padding-right:max(5vw,16px,env(safe-area-inset-right,0px))}
.wrap{max-width:1240px;margin:0 auto}
h1,h2{font-family:Unbounded,Onest,sans-serif;font-weight:600;letter-spacing:-.02em;line-height:1.1;margin:0}
h1{font-size:clamp(30px,4.4vw,50px)}
h2{font-size:clamp(22px,2.6vw,30px);margin-bottom:8px}
h3{font-size:16px;font-weight:600;margin:0}
.hero{background:var(--card);color:#fff;border-radius:0 0 28px 28px}
.hero p{color:#d9d3f2;max-width:68ch;margin:12px 0 0}
.figs{display:grid;grid-template-columns:repeat(auto-fit,minmax(9em,1fr));gap:16px;margin-top:28px}
.figs div{border-top:1px solid #4b4680;padding-top:10px}
.figs b{display:block;font-family:Unbounded,Onest,sans-serif;font-size:clamp(26px,3vw,36px);font-weight:600;white-space:nowrap}
.figs span{color:#c9c2ea;font-size:14px}
.chart{margin-top:8px}
.row{display:grid;grid-template-columns:minmax(0,13em) 2.5em minmax(0,1fr);align-items:center;gap:12px;padding:7px 0;border-bottom:1px solid var(--line);color:inherit;text-decoration:none}
.row:hover .rname{color:var(--violet)}
.rname{font-size:15px}
.rcount{color:var(--ink2);font-size:14px;text-align:right;font-variant-numeric:tabular-nums}
.track{position:relative;height:18px;background:linear-gradient(90deg,var(--lav) calc(${ ( LIMIT / scale ) * 100 }%),transparent 0)}
.track::after{content:"";position:absolute;left:${ ( LIMIT / scale ) * 100 }%;top:-6px;bottom:-6px;border-left:2px solid var(--ink)}
.dot{position:absolute;top:4px;width:10px;height:10px;margin-left:-5px;border-radius:50%;background:var(--violet);opacity:.75}
.dot.bad{background:var(--bad);opacity:1}
.axisrow{border-bottom:0;padding:0}
.axis{position:relative;height:24px;font-size:13px;color:var(--ink2)}
.axis span{position:absolute;transform:translateX(-50%);top:4px;white-space:nowrap}
.axis span:first-child{transform:none}
.axis span:last-child{transform:translateX(-100%)}
.legend{font-size:14px;color:var(--ink2);margin:10px 0 0}
.notes{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,26em),1fr));gap:24px;background:var(--lav)}
.notes ul{margin:8px 0 0;padding-left:18px;font-size:15px}
.notes li{margin:6px 0}
details summary{cursor:pointer;font-weight:600;color:var(--violet)}
.cols{display:grid;grid-template-columns:repeat(3,1fr);max-width:${ COL * 3 + 36 }px;color:var(--ink2);font-size:14px;margin:12px 0 8px}
.item{padding:14px 0;border-top:1px solid var(--line)}
.ihead{display:flex;flex-wrap:wrap;justify-content:space-between;gap:4px 16px;margin-bottom:10px}
.val{font-variant-numeric:tabular-nums;color:var(--ink2);white-space:nowrap}
.is-bad .val{color:var(--bad);font-weight:600}
.shot{overflow-x:auto;max-height:720px;overflow-y:auto;border:1px solid var(--line);border-radius:12px;background:#fff}
.shot img{display:block;max-width:none;height:auto}
.muted{color:var(--ink2);font-weight:400}
@media(max-width:600px){.row{grid-template-columns:minmax(0,1fr) 2em}.track,.axis{grid-column:1/-1}.axisrow>span:empty{display:none}}
</style>
<header class="band hero"><div class="wrap">
<h1>${ passed === total ? `Все ${ total } ${ plural( total, 'сверка', 'сверки', 'сверок' ) } с макетами — в пределах ${ LIMIT } %` : `${ passed } из ${ total } сверок в пределах ${ LIMIT } %` }</h1>
<p>Каждый экран темы на стенде с демо-контентом сравнивается попиксельно с HTML-экспортом макета на ширинах 1280, 768 и 390 px. Порог ТЗ — до ${ LIMIT } % отличающихся пикселей; даты и счётчики скрыты. К макетам перед сравнением применены правки, согласованные с заказчиком (список ниже). ${ esc( date ) }</p>
<div class="figs"><div><b>${ total }</b><span>${ plural( total, 'сверка', 'сверки', 'сверок' ) }</span></div><div><b>${ tests.length }</b><span>${ plural( tests.length, 'раздел', 'раздела', 'разделов' ) }</span></div><div><b>${ pct( median ) }</b><span>медиана разницы</span></div><div><b>${ pct( max ) }</b><span>наибольшая разница</span></div></div>
</div></header>
<section class="band"><div class="wrap">
<h2>Разница по разделам</h2>
<div class="chart">${ rows }<div class="row axisrow"><span></span><span></span><span class="axis">${ ticks }</span></div></div>
<p class="legend">Точка — одна сверка (экран или блок на одной ширине). Черта — порог ${ LIMIT } %, слева от неё лавандовая зона допуска. Название раздела ведёт к снимкам.</p>
</div></section>
<section class="band notes"><div><h2>Согласованные отличия</h2><p>Внесены в макет перед сравнением; подробно — docs/inventory.md, раздел 12.</p><details><summary>${ approvedList.length } правок по макетам</summary><ul>${ approvedHtml }</ul></details></div>
<div><h2>Не сравниваются</h2><p>Переработаны по правкам заказчика; проверены поведение, размеры экранов и доступность.</p><ul>${ notHtml }</ul></div></section>
${ sections }`;
	fs.writeFileSync( path.join( DIR, 'index.html' ), html );
	console.log( `Отчёт: ${ path.relative( process.cwd(), path.join( DIR, 'index.html' ) ) } — ${ total } сверок, в пределах ${ LIMIT } %: ${ passed }, наибольшая разница ${ pct( max ) }` );
} )();
