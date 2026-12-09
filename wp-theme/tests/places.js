/**
 * Тест шага 8.1, этап 2 — «Блок сам знает, где стоит» (Trust\Blocks::place_open(),
 * assets/css/place.css).
 *
 * Запуск: node wp-theme/tests/places.js
 *
 * Все блоки темы (кроме первых экранов и блоков только для страниц — «Ответы SEO-специалистов»,
 * «Кейсы» с фильтрами) с данными превью (example.php) ставятся между абзацами в колонку текста:
 * статья, ответ на вопрос, документ, кейс — и на обычную страницу. Проверки (1280, 768, 390 px):
 * — в колонке текста у корня каждого блока класс is-in-text, на странице — нет;
 * — блок не шире колонки, ничего внутри не вылезает за блок (кроме прокручиваемых областей),
 *   у страницы нет прокрутки вбок;
 * — белый блок в тексте — без фона и отступов раздела, цветной — скруглённая карточка с отступами;
 * — раскладка — по ширине места, а не экрана: «Этапы работы» в колонке статьи на компьютере —
 *   в две колонки (как на странице при ширине до 760 px), рисунок у шапки раздела скрыт; в
 *   колонке на телефоне этапы — по нажатию;
 * — номера разделов кейса по порядку (и в редакторе, где каждый блок — своё место);
 * — редактор: в статье блок — в колонке текста (is-in-text, ширина текста), на странице — раздел
 *   во всю ширину;
 * — снимки всех мест (output/places-*.png), консоль и журнал ошибок пусты.
 */

const path = require( 'path' );
const { launch, URL, OUT, check, finish, clearLog, checkLog, collectConsoleErrors, login, wp } = require( './lib' );

const MARK = 'Тест 8.1 место';
// Только для страниц — тот же список, что у темы (Trust\Allowed_Blocks::PAGES_ONLY).
const PAGE_ONLY = JSON.parse( wp( 'eval', 'echo wp_json_encode( array_map( static fn( $n ) => substr( $n, 6 ), Trust\\Allowed_Blocks::PAGES_ONLY ) );' ) );
// Состав команды в превью — из данных кейса (сотрудники сайта): в других местах блок без своего
// списка не выводится. «Динамика ключевых слов» в превью — со своими строками и выводится везде.
const CASE_DATA = [ 'case-team' ];
const INNER = '<!-- wp:paragraph --><p>Абзац внутри блока.</p><!-- /wp:paragraph -->\n\n<!-- wp:list --><ul class="wp-block-list"><!-- wp:list-item --><li>Пункт списка</li><!-- /wp:list-item --></ul><!-- /wp:list -->';

const php = ( s ) => "'" + s.replace( /\\/g, '\\\\' ).replace( /'/g, "\\'" ) + "'";
const NAMES = wp( 'eval', 'echo implode( ",", Trust\\Blocks::names() );' ).split( ',' ).filter( ( n ) => ! n.startsWith( 'hero-' ) && ! PAGE_ONLY.includes( n ) );

/**
 * Разметка блоков с данными превью (картинки — первая картинка медиатеки); перед каждым —
 * абзац «Перед блоком <имя>.».
 *
 * @param {string[]} names Блоки.
 * @return {string} Разметка.
 */
function markup( names ) {
	return wp( 'eval', `$out = array();
		$img = (int) current( get_posts( array( 'post_type' => 'attachment', 'post_mime_type' => 'image', 'numberposts' => 1, 'fields' => 'ids' ) ) );
		$slide = array( 'image' => $img, 'alt' => 'Слайд', 'title' => 'Заголовок слайда', 'text' => 'Текст слайда.' );
		$data = array(
			'image'          => array( 'image' => $img ),
			'video'          => array( 'poster' => $img ),
			'file'           => array( 'file' => $img ),
			'cases-carousel' => array( 'slides' => array( $slide, $slide, $slide ) ),
		);
		foreach ( explode( ',', ${ php( names.join( ',' ) ) } ) as $n ) {
			$f = TRUST_DIR . '/blocks/' . $n . '/example.php';
			$v = array_merge( is_readable( $f ) ? require $f : array(), $data[ $n ] ?? array() );
			$inner = isset( $v['inner_blocks'] ) ? ${ php( INNER ) } : '';
			unset( $v['inner_blocks'] );
			$out[] = '<!-- wp:paragraph --><p>Перед блоком ' . $n . '.</p><!-- /wp:paragraph -->';
			$out[] = Trust\\Blocks::serialize( $n, $v, $inner );
		}
		$out[] = '<!-- wp:paragraph --><p>Последний абзац.</p><!-- /wp:paragraph -->';
		echo implode( "\\n\\n", $out );` );
}

/** Создаёт опубликованную запись: ID. extra — PHP после вставки ($id). */
function create( type, title, content, extra = '' ) {
	return Number( wp( 'eval', `$id = wp_insert_post( wp_slash( array( 'post_type' => '${ type }', 'post_status' => 'publish', 'post_title' => '${ MARK } ${ title }', 'post_content' => ${ php( content ) } ) ) ); ${ extra } echo $id;` ) );
}

/**
 * Блоки в месте: по абзацу «Перед блоком <имя>.» — следующий элемент (в кейсе абзац в обёртке
 * .prose — следующий за ней). Для каждого: есть ли, is-in-text, фон, отступы, скругление, ширина
 * относительно колонки, что вылезает за блок.
 *
 * @param {import('playwright').Page} page Страница.
 * @param {string}                    col  Колонка (место).
 */
function blocks( page, col ) {
	return page.evaluate( ( col ) => {
		const column = document.querySelector( col );
		const c = column.getBoundingClientRect();
		const clips = ( el, root ) => {
			for ( let a = el.parentElement; a && a !== root.parentElement; a = a.parentElement ) {
				const cs = getComputedStyle( a );
				if ( 'visible' !== cs.overflowX || 'visible' !== cs.overflowY ) {
					return true;
				}
			}
			return false;
		};
		const out = {};
		[ ...column.querySelectorAll( 'p' ) ].forEach( ( p ) => {
			const m = /^Перед блоком ([a-z-]+)\.$/.exec( p.textContent.trim() );
			if ( ! m ) {
				return;
			}
			let next = p.nextElementSibling;
			if ( ! next && p.parentElement.matches( '.prose' ) && p.parentElement !== column ) {
				next = p.parentElement.nextElementSibling;
			}
			if ( ! next || ( 'P' === next.tagName && /^(Перед блоком|Последний абзац)/.test( next.textContent.trim() ) ) || next.matches( '.prose:not(.text-place)' ) ) {
				out[ m[ 1 ] ] = null;
				return;
			}
			const r = next.getBoundingClientRect();
			const cs = getComputedStyle( next );
			let over = '';
			for ( const el of next.querySelectorAll( '*' ) ) {
				const e = el.getBoundingClientRect();
				// Без размера, закреплённые и спрятанные за экраном (поле-ловушка форм) — не в счёт.
				if ( ! e.width || e.right <= 0 || 'fixed' === getComputedStyle( el ).position || clips( el, next ) ) {
					continue;
				}
				if ( e.right > r.right + 1.5 || e.left < r.left - 1.5 ) {
					over = `${ el.tagName.toLowerCase() }.${ [ ...el.classList ].join( '.' ) } ${ Math.round( e.left - r.left ) }..${ Math.round( e.right - r.left ) } из ${ Math.round( r.width ) }`;
					break;
				}
			}
			out[ m[ 1 ] ] = {
				cls: next.className,
				inText: next.classList.contains( 'is-in-text' ),
				// «Обсудим ваш проект» и «Задать вопрос» — сама тёмная карточка: в тексте без фона раздела.
				white: next.classList.contains( 'trust-bg-white' ) || next.classList.contains( 'dark-card-sec' ),
				coloured: /trust-bg-(lavender|violet|indigo)/.test( next.className ) && ! next.classList.contains( 'dark-card-sec' ),
				bg: cs.backgroundColor,
				pad: parseFloat( cs.paddingTop ) + parseFloat( cs.paddingLeft ),
				radius: parseFloat( cs.borderTopLeftRadius ),
				inside: r.left >= c.left - 1 && r.right <= c.right + 1,
				narrow: Math.round( c.width - r.width ),
				over,
			};
		} );
		return {
			blocks: out,
			col: Math.round( c.width ),
			scroll: document.documentElement.scrollWidth - document.documentElement.clientWidth,
		};
	}, col );
}

/**
 * Номера разделов кейса (счётчик CSS case-section) — по порядку на странице. Значение счётчика
 * не прочитать из JavaScript: номер выводится своим стилем счёта — столько букв «M», сколько
 * номер, — и считается по ширине. Выполняется в странице (или в окне редактора).
 *
 * @return {number[]} Номера.
 */
function caseNums() {
	const st = document.createElement( 'style' );
	st.textContent = '@counter-style trust-probe { system: additive; additive-symbols: 1 "M"; }'
		+ '.b-case__num { display: inline-block !important; width: auto !important; min-width: 0 !important; padding: 0 !important; border: 0 !important; font-size: 0 !important; }'
		+ '.b-case__num::before { content: counter(case-section, trust-probe) !important; font: 20px/1 monospace !important; letter-spacing: 0 !important; margin: 0 !important; }';
	document.head.appendChild( st );
	const probe = document.createElement( 'span' );
	probe.style.cssText = 'position: absolute; font: 20px/1 monospace; letter-spacing: 0';
	probe.textContent = 'M';
	document.body.appendChild( probe );
	const one = probe.getBoundingClientRect().width;
	const nums = [ ...document.querySelectorAll( '.b-case__num' ) ].map( ( n ) => Math.round( n.getBoundingClientRect().width / one ) );
	st.remove();
	probe.remove();
	return nums;
}

( async () => {
	clearLog();
	const browser = await launch();
	const temp = [];
	try {
		const all = markup( NAMES );
		const post = create( 'post', 'статья', all );
		const question = create( 'question', 'ответ', all, "update_post_meta( $id, 'trust_question', 'Текст вопроса.' ); update_post_meta( $id, 'trust_asker', 'Тест' );" );
		// Документ — с разделами (H2), как настоящие: рядом содержание (от двух разделов), колонка
		// текста — 820–854 px.
		const h2 = ( t ) => `<!-- wp:heading --><h2 class="wp-block-heading">${ t }</h2><!-- /wp:heading -->\n\n`;
		const doc = create( 'page', 'документ', h2( 'Первый раздел' ) + '<!-- wp:paragraph --><p>Текст раздела.</p><!-- /wp:paragraph -->\n\n' + h2( 'Второй раздел' ) + all, "update_post_meta( $id, '_wp_page_template', 'templates/document.php' );" );
		// Кейс — с позициями и командой демо-кейса (для «Динамики ключевых слов» и «Команды»).
		const caseId = create( 'case', 'кейс', all, `$from = (int) current( get_posts( array( 'post_type' => 'case', 'numberposts' => 1, 'fields' => 'ids', 'meta_key' => 'trust_positions', 'meta_compare' => '>', 'meta_value' => '0' ) ) );
			foreach ( get_post_meta( $from ) as $k => $vals ) {
				if ( preg_match( '/^_?trust_(positions|team|region)/', $k ) ) {
					update_post_meta( $id, $k, maybe_unserialize( $vals[0] ) );
				}
			}` );
		const pageId = create( 'page', 'страница', all );
		temp.push( post, question, doc, caseId, pageId );

		const PLACES = [
			{ key: 'post', name: 'Статья', id: post, col: '.post-text' },
			{ key: 'answer', name: 'Ответ', id: question, col: '.answer__main' },
			{ key: 'document', name: 'Документ', id: doc, col: '.doc-content', page: true },
			{ key: 'case', name: 'Кейс', id: caseId, col: '.case-main' },
		];
		const errors = [];

		for ( const width of [ 1280, 768, 390 ] ) {
			const page = await browser.newPage( { viewport: { width, height: 900 } } );
			errors.push( ...collectConsoleErrors( page ) );
			for ( const place of PLACES ) {
				await page.goto( `${ URL }/?${ place.page ? 'page_id' : 'p' }=${ place.id }`, { waitUntil: 'networkidle' } );
				await page.evaluate( () => document.fonts.ready );
				const s = await blocks( page, place.col );
				const list = Object.entries( s.blocks );
				const rendered = list.filter( ( [ , b ] ) => b );
				const missing = NAMES.filter( ( n ) => ! ( n in s.blocks ) );
				const empty = list.filter( ( [ n, b ] ) => ! b && ( 'case' === place.key || ! CASE_DATA.includes( n ) ) ).map( ( [ n ] ) => n );
				const label = `${ place.name }, ${ width } px (колонка ${ s.col } px)`;
				check( `${ label }: все блоки на месте, у каждого is-in-text`,
					0 === missing.length && 0 === empty.length && rendered.every( ( [ , b ] ) => b.inText ),
					JSON.stringify( { missing, empty, noMark: rendered.filter( ( [ , b ] ) => ! b.inText ).map( ( [ n ] ) => n ) } ) );
				const outside = rendered.filter( ( [ , b ] ) => ! b.inside ).map( ( [ n ] ) => n );
				// Место блока (контейнер колонки) — его ширина: иначе раскладка считалась бы по чужой ширине.
				const narrow = rendered.filter( ( [ , b ] ) => b.narrow > 40 ).map( ( [ n, b ] ) => `${ n }: на ${ b.narrow } px уже` );
				const over = rendered.filter( ( [ , b ] ) => b.over ).map( ( [ n, b ] ) => `${ n }: ${ b.over }` );
				check( `${ label }: блоки по ширине колонки (не шире, не уже чем на 40 px), ничего не вылезает, прокрутки вбок нет`,
					0 === outside.length && 0 === narrow.length && 0 === over.length && s.scroll <= 0,
					JSON.stringify( { outside, narrow, over: over.slice( 0, 6 ), scroll: s.scroll } ) );
				const whiteBad = rendered.filter( ( [ , b ] ) => b.white && ( 'rgba(0, 0, 0, 0)' !== b.bg || b.pad > 0 ) ).map( ( [ n, b ] ) => `${ n }: ${ b.bg } ${ b.pad }` );
				const cardBad = rendered.filter( ( [ , b ] ) => b.coloured && ( b.radius < 16 || b.pad < 40 ) ).map( ( [ n, b ] ) => `${ n }: r${ b.radius } p${ b.pad }` );
				check( `${ label }: белый блок — без фона и отступов раздела, цветной — скруглённая карточка`,
					0 === whiteBad.length && 0 === cardBad.length, JSON.stringify( { whiteBad, cardBad } ) );
				if ( 1280 === width || 390 === width ) {
					await page.addStyleTag( { content: '.site-header, .post-toc-bar, .doc-toc-bar { position: static !important; }' } );
					await page.locator( place.col ).screenshot( { path: path.join( OUT, `places-${ place.key }-${ width }.png` ) } );
				}
			}

			// Раскладка по ширине места: этапы и рисунок у шапки раздела — в статье и на странице.
			await page.goto( `${ URL }/?p=${ post }`, { waitUntil: 'networkidle' } );
			const inPost = await page.evaluate( () => {
				const list = document.querySelector( '.post-text .b-stages__list' );
				const item = document.querySelector( '.post-text .b-stages__item' );
				// Пункты бокового содержания; «Комментарии» шаблон добавляет сам (раздел под статьёй).
				const toc = [ ...document.querySelectorAll( '.post-side .post-toc .post-toc__link' ) ].filter( ( a ) => '#comments' !== a.hash );
				return {
					cols: list ? getComputedStyle( list ).gridTemplateColumns.split( ' ' ).length : 0,
					tap: item ? getComputedStyle( item ).getPropertyValue( '--b-stages-tap' ).trim() : '',
					art: [ ...document.querySelectorAll( '.post-text .section-art' ) ].filter( ( a ) => 'none' !== getComputedStyle( a ).display ).length,
					toc: toc.map( ( a ) => a.lastChild.textContent.trim() ),
					// Каждый пункт ведёт к заголовку H2 в колонке текста вне окон (<dialog>).
					tocBroken: toc.filter( ( a ) => {
						const h = document.getElementById( decodeURIComponent( a.hash.slice( 1 ) ) );
						return ! h || 'H2' !== h.tagName || ! h.closest( '.post-text' ) || h.closest( 'dialog' );
					} ).map( ( a ) => a.textContent.trim() ),
				};
			} );
			await page.goto( `${ URL }/?page_id=${ pageId }`, { waitUntil: 'networkidle' } );
			const onPage = await page.evaluate( () => {
				const list = document.querySelector( 'main .b-stages__list' );
				return {
					marked: document.querySelectorAll( 'main .is-in-text' ).length,
					cols: list ? getComputedStyle( list ).gridTemplateColumns.split( ' ' ).length : 0,
					art: [ ...document.querySelectorAll( 'main .section-art' ) ].filter( ( a ) => 'none' !== getComputedStyle( a ).display ).length,
					scroll: document.documentElement.scrollWidth - document.documentElement.clientWidth,
				};
			} );
			check( `Страница, ${ width } px: блоки — разделы (без is-in-text), прокрутки вбок нет`, 0 === onPage.marked && onPage.scroll <= 0, JSON.stringify( onPage ) );
			if ( 1280 === width ) {
				check( 'Раскладка по месту, 1280 px: «Этапы работы» в колонке статьи — 2 колонки, на странице — больше; рисунок у шапки раздела в статье скрыт, на странице виден',
					2 === inPost.cols && onPage.cols > 2 && 0 === inPost.art && onPage.art > 0, JSON.stringify( { ...inPost, toc: undefined }, null, 0 ) + ' ' + JSON.stringify( onPage ) );
				check( 'Содержание статьи: заголовки блоков в нём («Наши преимущества», «Этапы работы»), заголовков окон («Сообщение отправлено») нет, каждый пункт ведёт к H2 текста',
					inPost.toc.includes( 'Наши преимущества' ) && inPost.toc.includes( 'Этапы работы' ) && ! inPost.toc.some( ( t ) => /отправлено|Написать руководителю/.test( t ) ) && 0 === inPost.tocBroken.length,
					JSON.stringify( { toc: inPost.toc, broken: inPost.tocBroken } ) );
			}
			if ( 390 === width ) {
				check( 'Раскладка по месту, 390 px: этапы в колонке статьи — в одну колонку, по нажатию', 1 === inPost.cols && '1' === inPost.tap, JSON.stringify( inPost ) );
			}
			await page.close();
		}

		// Номера разделов кейса — по порядку блоков.
		const casePage = await browser.newPage( { viewport: { width: 1280, height: 900 } } );
		await casePage.goto( `${ URL }/?p=${ caseId }`, { waitUntil: 'networkidle' } );
		const nums = await casePage.evaluate( caseNums );
		check( 'Кейс: номера разделов по порядку (01, 02, …)', nums.length >= 5 && nums.every( ( n, i ) => n === i + 1 ), JSON.stringify( nums ) );
		await casePage.close();
		check( 'Консоль браузера на сайте без ошибок', 0 === errors.length, errors.slice( 0, 3 ).join( ' | ' ) );

		// ===== Редактор: статья (колонка текста), кейс (номера разделов), страница (раздел) =====
		const few = [ 'stages', 'advantages', 'cta' ];
		const editPost = create( 'post', 'редактор статьи', markup( few ) );
		const editPage = create( 'page', 'редактор страницы', markup( few ) );
		const editCase = create( 'case', 'редактор кейса', markup( [ 'case-task', 'case-obstacles', 'case-work' ] ) );
		temp.push( editPost, editPage, editCase );
		const editor = await browser.newPage( { viewport: { width: 1600, height: 1000 } } );
		const editorErrors = collectConsoleErrors( editor );
		await login( editor );
		const preview = async ( id, wait ) => {
			await editor.goto( `${ URL }/wp-admin/post.php?post=${ id }&action=edit` );
			await editor.waitForFunction( () => window.wp && wp.data && wp.data.select( 'core/block-editor' ) && wp.data.select( 'core/block-editor' ).getBlocks().length, null, { timeout: 60000 } );
			const canvas = editor.frameLocator( 'iframe[name="editor-canvas"]' );
			await canvas.locator( wait ).first().waitFor( { timeout: 60000 } );
			await editor.waitForTimeout( 1500 );
			const nums = await canvas.locator( 'body' ).evaluate( caseNums );
			const res = await canvas.locator( 'body' ).evaluate( () => {
				const root = document.querySelector( '.is-root-container' ).getBoundingClientRect().width;
				return {
					root: Math.round( root ),
					blocks: [ ...document.querySelectorAll( '.is-root-container > .wp-block[data-type^="trust/"]' ) ].map( ( w ) => [
						w.dataset.type.replace( 'trust/', '' ),
						!! w.querySelector( '.is-in-text' ),
						Math.round( w.getBoundingClientRect().width ),
					] ),
				};
			} );
			return { ...res, nums };
		};
		const ep = await preview( editPost, '.b-cta' );
		check( 'Редактор статьи: блоки — в колонке текста (is-in-text, ширина текста ≤ 800 px)',
			3 === ep.blocks.length && ep.blocks.every( ( [ , mark, w ] ) => mark && w <= 800 && w >= 600 ), JSON.stringify( ep ) );
		const eg = await preview( editPage, '.b-cta' );
		check( 'Редактор страницы: блоки — разделы во всю ширину (без is-in-text)',
			3 === eg.blocks.length && eg.blocks.every( ( [ , mark, w ] ) => ! mark && w >= eg.root - 2 && w > 900 ), JSON.stringify( eg ) );
		const ec = await preview( editCase, '.b-case-work' );
		check( 'Редактор кейса: номера разделов по порядку (01, 02, 03)', '[1,2,3]' === JSON.stringify( ec.nums ), JSON.stringify( ec.nums ) );
		check( 'Редактор без ошибок JavaScript', 0 === editorErrors.length, editorErrors.slice( 0, 3 ).join( ' | ' ) );
		await editor.close();
	} finally {
		temp.forEach( ( id ) => wp( 'post', 'delete', String( id ), '--force' ) );
	}

	await browser.close();
	checkLog();
	finish();
} )().catch( ( e ) => {
	console.error( e );
	process.exit( 1 );
} );
