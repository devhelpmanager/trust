/**
 * Страж «одно правило — один источник» (шаг 8.1, этап 6; ТЗ, раздел 3, п. 9).
 *
 * Часть 1 — правила в коде (без браузера):
 * - файлы страниц (post.css, answer.css, document.css и др.) не оформляют блоки: правила с
 *   классом блока .b-… задают только место блока (ширина, отступы, flex; display — только для
 *   печати) и не заходят внутрь блока;
 * - элементы текста (абзацы, заголовки, списки, цитаты, таблицы, картинки) оформляет только
 *   content.css: в файлах страниц правил для них нет (кроме нумерации разделов документа);
 * - стили блоков (кроме первых экранов) зависят от ширины места, а не экрана: нет @media по
 *   ширине; единицы vw — только у первых экранов и блоков, которые по макетам стоят в тексте;
 * - месяцы и склонение — только Trust\Ru и assets/js/ru.js; скрипт просмотра картинок подключает
 *   только Trust\Content (и block.json блоков);
 * - общие части описаны один раз: .zoom-host/.zoom-badge, .sticky-side, .more-sec/.more-grid —
 *   в main.css, .hero-box/.hero-circle — в hero.css; position: sticky — только у шапки, общей
 *   боковой колонки, «Бриф отправлен» и полосы содержания статьи.
 *
 * Часть 2 — скрытые демо-записи «Проверка оформления» и «Все блоки» (demo/checks.php):
 * - посетителю не видны (404), их нет в картах сайта и в блоге;
 * - у редакции открываются; в пяти местах (статья, ответ, кейс, документ, обычная страница)
 *   каждый элемент текста выглядит одинаково (цвет, шрифт, начертание, маркеры, рамки, фон);
 *   размеры — одинаковые в статье, ответе и кейсе (у документа и страницы свои по ТЗ);
 * - блоки в тексте статьи, ответа, кейса и документа выглядят одинаково (фон, скругление, шрифт,
 *   цвет и размер заголовка — кроме компактного документа), на обычной странице блок — раздел;
 * - «Все блоки»: каждый блок, который можно поставить в запись, выведен в колонке текста, без
 *   прокрутки вбок на 1280 и 390 px; без ошибок JS и записей в журнале.
 *
 * Запуск: node wp-theme/tests/guard.js (стенд — wp-theme/bin/local.sh start; демо —
 * wp trust demo import).
 *
 * @package Trust
 */

const fs = require( 'fs' );
const path = require( 'path' );
const { launch, URL, check, finish, clearLog, checkLog, collectConsoleErrors, login, wp } = require( './lib' );

const THEME = path.join( __dirname, '..', 'trust' );
const read = ( file ) => fs.readFileSync( path.join( THEME, file ), 'utf8' );

// Файлы стилей шаблонов страниц (не блоков и не общих компонентов).
const PAGE_CSS = [ 'main', 'post', 'answer', 'document', 'tag', 'rubric', 'author', 'blog', 'not-found', 'materials' ].map( ( n ) => `assets/css/${ n }.css` );
// Свойства, которыми страница ставит блок на место (не меняя его вид).
const PLACE_PROPS = [ 'margin', 'margin-top', 'margin-bottom', 'margin-left', 'margin-right', 'margin-block', 'margin-inline', 'max-width', 'min-width', 'width', 'flex', 'flex-basis', 'flex-grow', 'flex-shrink', 'order' ];
// Блоки, которые по макетам стоят в тексте и задают отступы в vw (решено на этапе 2).
const VW_BLOCKS = [ 'how-i-would', 'notice', 'quote' ];
const TEXT_EL = /(?:\.prose|\.post-text|\.answer-text|\.doc-content|\.case-text)\b[^,{]*?(?:^|[\s>+~(])(p|h[1-6]|ul|ol|li|blockquote|table|thead|tbody|tr|th|td|figure|figcaption|img|code|hr|cite|a|strong|em)(?![\w-])/;

/** Правила CSS: селектор, объявления, внешние @-правила. */
function rules( css ) {
	css = css.replace( /\/\*[\s\S]*?\*\//g, '' );
	const out = [];
	const stack = [];
	let buf = '';
	for ( const ch of css ) {
		if ( '{' === ch ) {
			stack.push( buf.trim() );
			buf = '';
		} else if ( '}' === ch ) {
			const head = stack.pop();
			if ( undefined !== head && ! head.startsWith( '@' ) ) {
				out.push( { sel: head, props: buf.split( ';' ).map( ( d ) => d.split( ':' )[ 0 ].trim() ).filter( Boolean ), at: stack.filter( ( s ) => s.startsWith( '@' ) ).join( ' ' ) } );
			}
			buf = '';
		} else {
			buf += ch;
		}
	}
	return out;
}

/** Файлы темы с расширением (рекурсивно, без vendor и node_modules; без сжатых копий *.min.css —
 * их делает bin/build-css.js из исходников, а совпадение с исходниками проверяет min.js). */
function files( dir, ext ) {
	const out = [];
	for ( const entry of fs.readdirSync( path.join( THEME, dir ), { withFileTypes: true } ) ) {
		const rel = path.join( dir, entry.name );
		if ( entry.isDirectory() && ! [ 'vendor', 'node_modules', 'fonts' ].includes( entry.name ) ) {
			out.push( ...files( rel, ext ) );
		} else if ( entry.isFile() && ! entry.name.endsWith( '.min.css' ) && ext.some( ( e ) => entry.name.endsWith( e ) ) ) {
			out.push( rel );
		}
	}
	return out;
}

/** Файлы, где встречается выражение. */
const where = ( list, re ) => list.filter( ( f ) => re.test( read( f ) ) );

// ===================== Часть 1: правила в коде =====================

function staticRules() {
	// Файлы страниц не оформляют блоки.
	const blockRules = [];
	for ( const file of PAGE_CSS ) {
		for ( const r of rules( read( file ) ) ) {
			if ( ! /\.b-[a-z]/.test( r.sel ) ) {
				continue;
			}
			const inside = /\.b-[a-z0-9-]+__/.test( r.sel ) || /\.b-[a-z0-9-]+(?:\.[\w-]+|:[\w-]+(?:\([^)]*\))?)*\s*(?:[>+~]\s*|\s+)[.#[\w*:]/.test( r.sel );
			const bad = r.props.filter( ( p ) => ! PLACE_PROPS.includes( p ) && ! ( 'display' === p && r.at.includes( 'print' ) ) );
			if ( inside || bad.length ) {
				blockRules.push( `${ file }: ${ r.sel.replace( /\s+/g, ' ' ) } {${ bad.join( ',' ) }}` );
			}
		}
	}
	check( 'Файлы страниц не оформляют блоки: правила с .b-… — только место блока (ширина, отступы, flex; display — для печати), внутрь блока не заходят', 0 === blockRules.length, blockRules.slice( 0, 5 ).join( ' | ' ) );

	// Элементы текста — только content.css.
	const textRules = [];
	for ( const file of PAGE_CSS ) {
		for ( const r of rules( read( file ) ) ) {
			if ( ! r.at.includes( 'print' ) && TEXT_EL.test( r.sel ) && ! r.sel.includes( 'doc--numbered' ) ) {
				textRules.push( `${ file }: ${ r.sel.replace( /\s+/g, ' ' ) }` );
			}
		}
	}
	check( 'Элементы текста (абзацы, заголовки, списки, цитаты, таблицы, картинки) оформляет только content.css; в файлах страниц — только нумерация разделов документа', 0 === textRules.length, textRules.slice( 0, 5 ).join( ' | ' ) );
	const proseOutside = PAGE_CSS.filter( ( f ) => rules( read( f ) ).some( ( r ) => /(^|[\s,>])\.prose\b/.test( r.sel ) ) );
	check( 'Правила .prose — только в content.css', 0 === proseOutside.length, proseOutside.join( ', ' ) );

	// Блоки зависят от ширины места, а не экрана.
	const blockCss = fs.readdirSync( path.join( THEME, 'blocks' ) ).filter( ( n ) => fs.existsSync( path.join( THEME, 'blocks', n, 'style.css' ) ) );
	const media = [];
	const vw = [];
	for ( const name of blockCss ) {
		const css = read( `blocks/${ name }/style.css` );
		if ( name.startsWith( 'hero-' ) ) {
			continue;
		}
		const m = css.replace( /\/\*[\s\S]*?\*\//g, '' ).match( /@media[^{]*\b(?:min|max)-width[^{]*/g );
		if ( m ) {
			media.push( `${ name }: ${ m[ 0 ].trim() }` );
		}
		if ( /[\d.]vw\b/.test( css.replace( /\/\*[\s\S]*?\*\//g, '' ) ) && ! VW_BLOCKS.includes( name ) ) {
			vw.push( name );
		}
	}
	check( 'Стили блоков (кроме первых экранов) — без @media по ширине экрана: раскладка по ширине места (@container place)', 0 === media.length, media.slice( 0, 5 ).join( ' | ' ) );
	check( `Единицы vw — только у первых экранов и блоков в тексте по макетам (${ VW_BLOCKS.join( ', ' ) })`, 0 === vw.length, vw.join( ', ' ) );

	// Дата и склонение — один источник.
	const code = files( '.', [ '.php', '.js' ] );
	const months = where( code, /['"]января['"]\s*,\s*['"]февраля['"]/ );
	const mod10 = where( code.filter( ( f ) => ! f.startsWith( 'demo' ) ), /%\s*10\b/ );
	check( 'Месяцы по-русски — только Trust\\Ru', 1 === months.length && months[ 0 ] === path.join( 'inc', 'class-ru.php' ), months.join( ', ' ) );
	check( 'Склонение по числу — только Trust\\Ru и assets/js/ru.js', JSON.stringify( mod10.sort() ) === JSON.stringify( [ path.join( 'assets', 'js', 'ru.js' ), path.join( 'inc', 'class-ru.php' ) ].sort() ), mod10.join( ', ' ) );

	// Просмотр картинок подключает сама картинка.
	const lightbox = where( code, /wp_enqueue_script\(\s*'trust-lightbox'/ );
	check( 'Скрипт просмотра картинок подключает только Trust\\Content (и block.json блоков)', 1 === lightbox.length && lightbox[ 0 ] === path.join( 'inc', 'class-content.php' ), lightbox.join( ', ' ) );
	check( 'lightbox.js не перечисляет места текста (.post-text, .answer-text)', ! /\.post-text|\.answer-text/.test( read( 'assets/js/lightbox.js' ) ) );

	// Общие части — один раз.
	const css = files( '.', [ '.css' ] );
	const defined = ( sel ) => css.filter( ( f ) => rules( read( f ) ).some( ( r ) => r.sel.split( ',' ).map( ( s ) => s.trim() ).includes( sel ) ) );
	const owners = { '.zoom-host': 'main', '.zoom-badge': 'main', '.sticky-side': 'main', '.more-sec': 'main', '.more-grid': 'main', '.hero-box': 'hero', '.hero-circle': 'hero' };
	const wrong = Object.entries( owners ).map( ( [ sel, file ] ) => [ sel, defined( sel ) ] ).filter( ( [ sel, list ] ) => 1 !== list.length || list[ 0 ] !== path.join( 'assets', 'css', `${ owners[ sel ] }.css` ) );
	check( 'Общие части описаны один раз: .zoom-host, .zoom-badge, .sticky-side, .more-sec, .more-grid — main.css; .hero-box, .hero-circle — hero.css', 0 === wrong.length, JSON.stringify( wrong ) );
	const stickyFiles = css.filter( ( f ) => /position\s*:\s*sticky/.test( read( f ).replace( /\/\*[\s\S]*?\*\//g, '' ) ) ).sort();
	check( 'position: sticky — только в main.css (шапка, .sticky-side, «Бриф отправлен») и у полосы содержания статьи (post.css)', JSON.stringify( stickyFiles ) === JSON.stringify( [ path.join( 'assets', 'css', 'main.css' ), path.join( 'assets', 'css', 'post.css' ) ] ), stickyFiles.join( ', ' ) );
}

// ===================== Часть 2: демо «Проверка оформления» =====================

const PLACES = [
	[ 'post', 'post', 'proverka-oformleniya' ],
	[ 'answer', 'question', 'proverka-oformleniya' ],
	[ 'case', 'case', 'proverka-oformleniya' ],
	[ 'document', 'page', 'proverka-oformleniya-dokument' ],
	[ 'page', 'page', 'proverka-oformleniya' ],
];
const ELEMENTS = {
	p: ( c ) => [ ...c.querySelectorAll( 'p' ) ].find( ( p ) => p.textContent.startsWith( 'Абзац после H2' ) ),
	a: ( c ) => c.querySelector( 'p a' ),
	code: ( c ) => c.querySelector( 'p code' ),
	h2: ( c ) => [ ...c.querySelectorAll( 'h2' ) ].find( ( h ) => h.textContent.includes( 'Заголовок второго уровня' ) ),
	h3: ( c ) => [ ...c.querySelectorAll( 'h3' ) ].find( ( h ) => h.textContent.includes( 'Заголовок третьего уровня' ) ),
	h4: ( c ) => [ ...c.querySelectorAll( 'h4' ) ].find( ( h ) => h.textContent.includes( 'Заголовок четвёртого уровня' ) ),
	ul: ( c ) => [ ...c.querySelectorAll( 'ul > li' ) ].find( ( li ) => li.textContent.startsWith( 'Пункт маркированного' ) ),
	ulNested: ( c ) => [ ...c.querySelectorAll( 'ul ul > li' ) ].find( ( li ) => li.textContent.startsWith( 'Вложенный пункт' ) ),
	ol: ( c ) => [ ...c.querySelectorAll( 'ol > li' ) ].find( ( li ) => li.textContent.startsWith( 'Первый шаг' ) ),
	quote: ( c ) => [ ...c.querySelectorAll( 'blockquote' ) ].find( ( q ) => q.textContent.includes( 'Обычная цитата' ) ),
	quoteAuthor: ( c ) => [ ...c.querySelectorAll( 'blockquote' ) ].find( ( q ) => q.textContent.includes( '«С автором»' ) ),
	quoteImportant: ( c ) => [ ...c.querySelectorAll( 'blockquote, aside' ) ].find( ( q ) => q.textContent.includes( '«Важно»: главная' ) ),
	th: ( c ) => c.querySelector( '.wp-block-table thead th' ),
	td: ( c ) => [ ...c.querySelectorAll( '.wp-block-table td' ) ].find( ( td ) => 'Скорость загрузки' === td.textContent.trim() ),
	img: ( c ) => c.querySelector( '.wp-block-image img' ),
	figcaption: ( c ) => c.querySelector( '.wp-block-image figcaption' ),
	hr: ( c ) => c.querySelector( 'hr' ),
};
// Вид без размеров: должен совпадать во всех пяти местах.
const LOOK = [ 'color', 'fontFamily', 'fontWeight', 'fontStyle', 'textDecorationLine', 'listStyleType', 'borderTopStyle', 'borderLeftStyle', 'borderLeftColor', 'borderTopColor', 'backgroundColor', 'textTransform' ];
// Размеры: совпадают в статье, ответе и кейсе (у документа и обычной страницы — свои по ТЗ).
const SIZE = [ 'fontSize', 'lineHeight', 'marginTop', 'marginBottom', 'paddingLeft', 'borderTopLeftRadius' ];
const BLOCKS = [ 'notice', 'image', 'video', 'faq', 'quote', 'how-i-would', 'case-positions', 'cta' ];

/** Вид элементов и блоков в месте. */
function snapshot( page ) {
	return page.evaluate( ( [ elements, look, size, blocks ] ) => {
		const first = [ ...document.querySelectorAll( 'main p' ) ].find( ( p ) => p.textContent.startsWith( 'Первый абзац' ) );
		const col = first.closest( '.prose' );
		const pick = ( el, props ) => {
			if ( ! el ) {
				return null;
			}
			const cs = getComputedStyle( el );
			return Object.fromEntries( props.map( ( p ) => [ p, cs[ p ] ] ) );
		};
		const els = {};
		for ( const [ key, src ] of Object.entries( elements ) ) {
			// eslint-disable-next-line no-new-func
			const el = new Function( 'c', `return (${ src })(c);` )( document.querySelector( 'main' ) );
			els[ key ] = el && col.contains( el ) ? { look: pick( el, look ), size: pick( el, size ) } : null;
		}
		// Блоки: подпись «Блок «…».» и следующий за ней корень блока (в кейсе подпись — в обёртке .prose).
		const out = {};
		[ ...document.querySelectorAll( 'main p' ) ].forEach( ( p ) => {
			const m = /^Блок «(.+)»\.$/.exec( p.textContent.trim() );
			if ( ! m ) {
				return;
			}
			// Подпись — последняя в своём тексте: блок — следующий за ней или за обёрткой текста
			// (.prose в кейсе, раздел «Блок с текстом» на обычной странице).
			let el = p;
			while ( ! el.nextElementSibling && el.parentElement && 'MAIN' !== el.parentElement.tagName ) {
				el = el.parentElement;
			}
			const next = el.nextElementSibling;
			if ( ! next || ! /(^|\s)b-[a-z]/.test( next.className ) ) {
				out[ m[ 1 ] ] = null;
				return;
			}
			const cs = getComputedStyle( next );
			const title = next.querySelector( 'h2, h3' );
			const ts = title ? getComputedStyle( title ) : null;
			out[ m[ 1 ] ] = {
				inText: next.classList.contains( 'is-in-text' ),
				look: { bg: cs.backgroundColor, radius: cs.borderTopLeftRadius, font: cs.fontFamily, color: cs.color, titleFont: ts && ts.fontFamily, titleColor: ts && ts.color, titleWeight: ts && ts.fontWeight },
				titleSize: ts && ts.fontSize,
			};
		} );
		return { els, blocks: out, count: Object.keys( out ).length, scroll: document.documentElement.scrollWidth > window.innerWidth + 1 };
	}, [ Object.fromEntries( Object.entries( ELEMENTS ).map( ( [ k, f ] ) => [ k, f.toString() ] ) ), LOOK, SIZE, BLOCKS ] );
}

( async () => {
	clearLog();
	staticRules();

	const ids = JSON.parse( wp( 'eval', `
		$out = array();
		foreach ( array( 'post' => 'proverka-oformleniya', 'question' => 'proverka-oformleniya', 'case' => 'proverka-oformleniya' ) as $type => $slug ) {
			$p = get_posts( array( 'post_type' => $type, 'name' => $slug, 'post_status' => array( 'publish', 'private' ), 'numberposts' => 1 ) );
			$out[ $type . ':' . $slug ] = $p ? array( $p[0]->ID, $p[0]->post_status, get_permalink( $p[0] ) ) : null;
		}
		$p = get_posts( array( 'post_type' => 'post', 'name' => 'vse-bloki', 'post_status' => array( 'publish', 'private' ), 'numberposts' => 1 ) );
		$out['post:vse-bloki'] = $p ? array( $p[0]->ID, $p[0]->post_status, get_permalink( $p[0] ) ) : null;
		foreach ( array( 'proverka-oformleniya', 'proverka-oformleniya-dokument' ) as $path ) {
			$p = get_page_by_path( $path );
			$out[ 'page:' . $path ] = $p ? array( $p->ID, $p->post_status, get_permalink( $p ), get_page_template_slug( $p ) ) : null;
		}
		echo wp_json_encode( $out );
	` ) );
	const all = Object.values( ids );
	check( 'Демо: шесть скрытых записей («Проверка оформления» — статья, ответ, кейс, документ, страница; «Все блоки») со статусом «Личное»; документ — шаблон документа',
		6 === all.length && all.every( ( r ) => r && 'private' === r[ 1 ] ) && 'templates/document.php' === ids[ 'page:proverka-oformleniya-dokument' ][ 3 ], JSON.stringify( ids ) );

	// Посетитель их не видит.
	// По одному запросу и с чтением ответа: встроенный сервер PHP обслуживает запросы по очереди.
	const anon = [];
	for ( const r of all ) {
		const res = await fetch( `${ URL }/?p=${ r[ 0 ] }&page_id=${ r[ 0 ] }` );
		await res.text();
		anon.push( res.status );
	}
	let maps = '';
	for ( const t of [ 'post', 'page', 'question', 'case' ] ) {
		const res = await fetch( `${ URL }/wp-sitemap-posts-${ t }-1.xml` );
		maps += await res.text();
	}
	const blog = await ( await fetch( `${ URL }/blog/` ) ).text();
	check( 'Посетителю скрытые записи не видны (404), их нет в картах сайта и в блоге', anon.every( ( s ) => 404 === s ) && ! /proverka-oformleniya|vse-bloki/.test( maps ) && ! /proverka-oformleniya|vse-bloki/.test( blog ), JSON.stringify( anon ) );

	const browser = await launch();
	const page = await browser.newPage( { viewport: { width: 1280, height: 900 } } );
	const errors = collectConsoleErrors( page );
	await login( page );
	await page.goto( `${ URL }/blog/` );
	const listed = await page.evaluate( () => [ ...document.querySelectorAll( 'main a' ) ].filter( ( a ) => /proverka-oformleniya|vse-bloki/.test( a.href ) ).length );
	check( 'У редакции скрытых записей тоже нет в списке блога (списки — только опубликованное)', 0 === listed, String( listed ) );

	// ===== Пять мест: один вид элементов и блоков =====
	const shots = {};
	for ( const [ key, type, slug ] of PLACES ) {
		const r = ids[ `${ type }:${ slug }` ];
		await page.goto( r[ 2 ] );
		await page.waitForLoadState( 'networkidle' ).catch( () => {} );
		shots[ key ] = await snapshot( page );
	}
	const keys = PLACES.map( ( p ) => p[ 0 ] );
	const missing = keys.flatMap( ( k ) => Object.entries( shots[ k ].els ).filter( ( [ , v ] ) => ! v ).map( ( [ e ] ) => `${ k }:${ e }` ) );
	check( 'Во всех пяти местах есть все элементы текста (в колонке текста .prose)', 0 === missing.length, missing.join( ', ' ) );
	const lookDiff = [];
	const sizeDiff = [];
	for ( const el of Object.keys( ELEMENTS ) ) {
		const base = shots.post.els[ el ];
		if ( ! base ) {
			continue;
		}
		for ( const k of keys.slice( 1 ) ) {
			const v = shots[ k ].els[ el ];
			if ( v && JSON.stringify( v.look ) !== JSON.stringify( base.look ) ) {
				lookDiff.push( `${ k }:${ el } ${ JSON.stringify( Object.fromEntries( Object.entries( v.look ).filter( ( [ p, x ] ) => x !== base.look[ p ] ) ) ) }` );
			}
			if ( v && [ 'answer', 'case' ].includes( k ) && JSON.stringify( v.size ) !== JSON.stringify( base.size ) ) {
				sizeDiff.push( `${ k }:${ el } ${ JSON.stringify( Object.fromEntries( Object.entries( v.size ).filter( ( [ p, x ] ) => x !== base.size[ p ] ) ) ) }` );
			}
		}
	}
	check( 'Каждый элемент текста выглядит одинаково в статье, ответе, кейсе, документе и на странице (цвет, шрифт, начертание, маркеры, рамки, фон)', 0 === lookDiff.length, lookDiff.slice( 0, 4 ).join( ' | ' ) );
	check( 'Размеры элементов текста одинаковые в статье, ответе и кейсе', 0 === sizeDiff.length, sizeDiff.slice( 0, 4 ).join( ' | ' ) );

	const titles = Object.keys( shots.post.blocks );
	const inText = [ 'post', 'answer', 'case', 'document' ];
	const blockMissing = keys.flatMap( ( k ) => titles.filter( ( t ) => ! shots[ k ].blocks[ t ] ).map( ( t ) => `${ k }:${ t }` ) );
	check( `Во всех местах — ${ BLOCKS.length } блоков «Проверки оформления»`, BLOCKS.length === titles.length && 0 === blockMissing.length, blockMissing.join( ', ' ) );
	const placeWrong = keys.flatMap( ( k ) => titles.filter( ( t ) => shots[ k ].blocks[ t ] && shots[ k ].blocks[ t ].inText !== inText.includes( k ) ).map( ( t ) => `${ k }:${ t }` ) );
	check( 'В статье, ответе, кейсе и документе блоки — в колонке текста (is-in-text), на обычной странице — разделами', 0 === placeWrong.length, placeWrong.join( ', ' ) );
	const blockDiff = [];
	for ( const t of titles ) {
		const base = shots.post.blocks[ t ];
		for ( const k of [ 'answer', 'case', 'document' ] ) {
			const v = shots[ k ].blocks[ t ];
			if ( base && v && JSON.stringify( v.look ) !== JSON.stringify( base.look ) ) {
				blockDiff.push( `${ k }:${ t } ${ JSON.stringify( Object.fromEntries( Object.entries( v.look ).filter( ( [ p, x ] ) => x !== base.look[ p ] ) ) ) }` );
			}
			if ( base && v && 'document' !== k && v.titleSize !== base.titleSize ) {
				blockDiff.push( `${ k }:${ t } title ${ v.titleSize } ≠ ${ base.titleSize }` );
			}
		}
	}
	check( 'Блоки в тексте выглядят одинаково в статье, ответе, кейсе и документе (фон, скругление, шрифт, цвет и начертание заголовка; размер заголовка — кроме компактного документа)', 0 === blockDiff.length, blockDiff.slice( 0, 4 ).join( ' | ' ) );
	const scroll = keys.filter( ( k ) => shots[ k ].scroll );
	check( 'На 1280 px нет прокрутки вбок', 0 === scroll.length, scroll.join( ', ' ) );

	// ===== «Все блоки» =====
	const allowed = JSON.parse( wp( 'eval', `echo wp_json_encode( array_values( array_map( static fn( $n ) => WP_Block_Type_Registry::get_instance()->get_registered( $n )->title, array_filter( Trust\\Allowed_Blocks::for_post_type( 'post' ), static fn( $n ) => str_starts_with( $n, 'trust/' ) ) ) ) );` ) );
	const allBlocks = {};
	for ( const width of [ 1280, 390 ] ) {
		await page.setViewportSize( { width, height: 900 } );
		await page.goto( ids[ 'post:vse-bloki' ][ 2 ] );
		await page.waitForLoadState( 'networkidle' ).catch( () => {} );
		allBlocks[ width ] = await page.evaluate( () => {
			const out = {};
			[ ...document.querySelectorAll( 'main p' ) ].forEach( ( p ) => {
				const m = /^Блок «(.+)»\.$/.exec( p.textContent.trim() );
				if ( m ) {
					const next = p.nextElementSibling || ( p.parentElement.matches( '.prose' ) ? p.parentElement.nextElementSibling : null );
					out[ m[ 1 ] ] = !! next && /(^|\s)b-[a-z]/.test( next.className ) && next.classList.contains( 'is-in-text' );
				}
			} );
			return { out, scroll: document.documentElement.scrollWidth > window.innerWidth + 1 };
		} );
	}
	const labelled = Object.keys( allBlocks[ 1280 ].out );
	// Без данных сайта не выводятся: «Кто работал над проектом» вне кейса — без своего списка сотрудников.
	const NEED_DATA = [ 'Кто работал над проектом' ];
	const notShown = labelled.filter( ( t ) => ! allBlocks[ 1280 ].out[ t ] && ! NEED_DATA.includes( t ) );
	check( '«Все блоки»: подписаны все блоки, которые можно поставить в запись, в порядке групп', JSON.stringify( labelled ) === JSON.stringify( allowed ), `${ labelled.length } из ${ allowed.length }` );
	check( '«Все блоки»: каждый блок выведен в колонке текста (кроме «Кто работал над проектом» — ему нужен список сотрудников)', 0 === notShown.length, notShown.join( ', ' ) );
	check( '«Все блоки»: нет прокрутки вбок на 1280 и 390 px', ! allBlocks[ 1280 ].scroll && ! allBlocks[ 390 ].scroll );
	check( 'Консоль браузера без ошибок', 0 === errors.length, errors.slice( 0, 3 ).join( ' | ' ) );

	await browser.close();
	checkLog();
	finish();
} )().catch( ( e ) => {
	console.error( e );
	process.exit( 1 );
} );
