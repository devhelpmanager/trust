/**
 * Тест шага 8.1, этап 1 — один источник оформления текста (assets/css/content.css, класс .prose).
 *
 * Запуск: node wp-theme/tests/prose.js
 *
 * Один и тот же набор элементов текста (абзацы, ссылка, жирный, код, H2–H4, списки, шаги, цитаты,
 * цитата «С автором», таблица с заголовками строк — термин и фраза, картинка с подписью, линия)
 * ставится во все места с текстом: статья (эталон), ответ на вопрос, документ, «Блок с текстом»,
 * текст прямо на обычной странице (Trust\Content — разметкой «Блока с текстом»), текст в кейсе
 * (колонка .prose). У каждого элемента сравнивается вид со статьёй (1280 и 390 px):
 * — цвет, шрифт, начертание, подчёркивание, маркеры, плашки, рамки, фон — везде как в статье;
 * — размеры и отступы — как в статье, кроме согласованных наборов: документ — компактный
 *   (.prose--compact: текст 16 px, H2 24 px), «Блок с текстом» и текст на странице — H2 как
 *   заголовок раздела (.prose--section).
 * Ещё: текст на странице обёрнут как «Блок с текстом», в кейсе — колонкой .prose; заголовок строки
 * таблицы из одного слова — термин (класс is-term), фраза — без него; стили текста подключены
 * (content.css) только там, где текст есть; журнал ошибок пуст.
 */

const { launch, URL, check, finish, clearLog, checkLog, collectConsoleErrors, wp } = require( './lib' );

const MARK = 'Тест 8.1 текст';

// Набор элементов текста (разметка блоков ядра).
const image = wp( 'eval', "$a = get_posts( array( 'post_type' => 'attachment', 'post_mime_type' => 'image', 'numberposts' => 1, 'fields' => 'ids' ) ); echo $a ? wp_get_attachment_image_url( $a[0], 'large' ) : '';" );
const FIXTURE = [
	'<!-- wp:paragraph --><p>Первый абзац со <a href="#x">ссылкой</a>, <strong>жирным</strong> и <code>кодом</code>.</p><!-- /wp:paragraph -->',
	'<!-- wp:heading --><h2 class="wp-block-heading">Заголовок второго уровня</h2><!-- /wp:heading -->',
	'<!-- wp:paragraph --><p>Абзац перед списком.</p><!-- /wp:paragraph -->',
	'<!-- wp:list --><ul class="wp-block-list"><!-- wp:list-item --><li>Пункт один</li><!-- /wp:list-item --><!-- wp:list-item --><li>Пункт два</li><!-- /wp:list-item --></ul><!-- /wp:list -->',
	'<!-- wp:heading {"level":3} --><h3 class="wp-block-heading">Заголовок третьего уровня</h3><!-- /wp:heading -->',
	'<!-- wp:list {"ordered":true} --><ol class="wp-block-list"><!-- wp:list-item --><li><strong>Шаг первый.</strong> Текст шага</li><!-- /wp:list-item --><!-- wp:list-item --><li>Второй шаг</li><!-- /wp:list-item --></ol><!-- /wp:list -->',
	'<!-- wp:heading {"level":4} --><h4 class="wp-block-heading">Заголовок четвёртого уровня</h4><!-- /wp:heading -->',
	'<!-- wp:paragraph --><p>Абзац перед цитатой.</p><!-- /wp:paragraph -->',
	'<!-- wp:quote --><blockquote class="wp-block-quote"><!-- wp:paragraph --><p>Обычная цитата.</p><!-- /wp:paragraph --><cite>Источник</cite></blockquote><!-- /wp:quote -->',
	'<!-- wp:quote {"className":"is-style-author"} --><blockquote class="wp-block-quote is-style-author"><!-- wp:paragraph --><p>Цитата с автором.</p><!-- /wp:paragraph --><cite>Анна Петрова<br>SEO-специалист</cite></blockquote><!-- /wp:quote -->',
	'<!-- wp:paragraph --><p>Абзац перед таблицей.</p><!-- /wp:paragraph -->',
	'<!-- wp:table {"className":"is-style-row-headers"} --><figure class="wp-block-table is-style-row-headers"><table><thead><tr><th>Директива</th><th>Что делает</th><th>Пример</th></tr></thead><tbody><tr><td>Disallow</td><td>Запрещает сканировать адреса</td><td><code>Disallow: /cart/</code></td></tr><tr><td>Строка с фразой</td><td>Текст ячейки</td><td>Текст</td></tr></tbody></table><figcaption class="wp-element-caption">Подпись таблицы</figcaption></figure><!-- /wp:table -->',
	image ? `<!-- wp:image --><figure class="wp-block-image"><img src="${ image }" alt="Картинка теста"/><figcaption class="wp-element-caption">Подпись картинки</figcaption></figure><!-- /wp:image -->` : '',
	'<!-- wp:separator --><hr class="wp-block-separator has-alpha-channel-opacity"/><!-- /wp:separator -->',
	'<!-- wp:paragraph --><p>Последний абзац.</p><!-- /wp:paragraph -->',
].filter( Boolean ).join( '\n\n' );

const php = ( s ) => "'" + s.replace( /\\/g, '\\\\' ).replace( /'/g, "\\'" ) + "'";

/** Создаёт запись: [ID]. extra — PHP после вставки ($id). */
function create( type, title, content, extra = '' ) {
	return Number( wp( 'eval', `$id = wp_insert_post( wp_slash( array( 'post_type' => '${ type }', 'post_status' => 'publish', 'post_title' => '${ MARK } ${ title }', 'post_content' => ${ content } ) ) ); ${ extra } echo $id;` ) );
}

// Свойства вида (одинаковы везде) и размеров (могут отличаться в согласованных наборах).
const LOOK = [ 'color', 'font-family', 'font-weight', 'font-style', 'letter-spacing-em', 'text-transform', 'text-decoration-line', 'background-color', 'background-image', 'border-top-style', 'border-top-color', 'border-left-style', 'border-left-color', 'border-left-width', 'border-top-left-radius', 'list-style-type', 'white-space', 'content', 'mask-image' ];
const SIZE = [ 'font-size', 'line-height', 'margin-top', 'margin-bottom', 'padding-top', 'padding-left', 'width', 'height', 'top', 'row-gap', 'min-height' ];

/**
 * Вид элементов текста в контейнере.
 *
 * @param {import('playwright').Page} page Страница.
 * @param {string}                    sel  Контейнер текста.
 */
function snapshot( page, sel ) {
	return page.evaluate( ( { sel, LOOK, SIZE } ) => {
		const root = document.querySelector( sel );
		if ( ! root ) {
			return null;
		}
		const ps = [ ...root.children ].filter( ( e ) => 'P' === e.tagName );
		const quotes = [ ...root.querySelectorAll( ':scope > blockquote' ) ];
		const table = root.querySelector( ':scope > .wp-block-table' );
		const items = {
			p: ps[ 0 ], 'p-before-list': ps[ 1 ], 'p-before-quote': ps[ 2 ], 'p-before-table': ps[ 3 ], 'p-last': ps[ ps.length - 1 ],
			a: ps[ 0 ] && ps[ 0 ].querySelector( 'a' ), strong: ps[ 0 ] && ps[ 0 ].querySelector( 'strong' ), code: ps[ 0 ] && ps[ 0 ].querySelector( 'code' ),
			h2: root.querySelector( ':scope > h2' ), h3: root.querySelector( ':scope > h3' ), h4: root.querySelector( ':scope > h4' ),
			ul: root.querySelector( ':scope > ul' ), 'ul li': root.querySelector( ':scope > ul > li' ), 'ul li::before': [ root.querySelector( ':scope > ul > li' ), '::before' ],
			ol: root.querySelector( ':scope > ol' ), 'ol li': root.querySelector( ':scope > ol > li' ), 'ol li::before': [ root.querySelector( ':scope > ol > li' ), '::before' ],
			'ol li strong': root.querySelector( ':scope > ol > li > strong' ),
			quote: quotes[ 0 ], 'quote p': quotes[ 0 ] && quotes[ 0 ].querySelector( 'p' ), 'quote cite': quotes[ 0 ] && quotes[ 0 ].querySelector( 'cite' ),
			author: quotes[ 1 ], 'author::before': [ quotes[ 1 ], '::before' ], 'author p': quotes[ 1 ] && quotes[ 1 ].querySelector( 'p' ),
			'author cite': quotes[ 1 ] && quotes[ 1 ].querySelector( 'cite' ), 'author cite::before': [ quotes[ 1 ] && quotes[ 1 ].querySelector( 'cite' ), '::before' ],
			table, 'thead th': table && table.querySelector( 'thead th' ), 'th.is-term': table && table.querySelector( 'tbody th.is-term' ),
			'th phrase': table && table.querySelector( 'tbody th:not(.is-term)' ), td: table && table.querySelector( 'tbody td' ),
			'td code': table && table.querySelector( 'td code' ), 'td::before': [ table && table.querySelector( 'tbody td[data-label]' ), '::before' ],
			'table caption': table && table.querySelector( 'figcaption' ),
			figure: root.querySelector( ':scope > .wp-block-image' ), img: root.querySelector( ':scope > .wp-block-image img' ),
			figcaption: root.querySelector( ':scope > .wp-block-image figcaption' ), hr: root.querySelector( ':scope > hr' ),
		};
		const out = {};
		for ( const [ key, value ] of Object.entries( items ) ) {
			const [ el, pseudo ] = Array.isArray( value ) ? value : [ value, null ];
			if ( ! el ) {
				out[ key ] = null;
				continue;
			}
			const cs = getComputedStyle( el, pseudo );
			out[ key ] = Object.fromEntries( LOOK.concat( SIZE ).map( ( prop ) => [ prop, cs.getPropertyValue( prop ) ] ) );
			// Межбуквенный интервал — в долях размера шрифта (у заголовков задан в em).
			out[ key ][ 'letter-spacing-em' ] = 'normal' === cs.letterSpacing ? 'normal' : ( parseFloat( cs.letterSpacing ) / parseFloat( cs.fontSize ) ).toFixed( 3 );
		}
		out[ '@cards' ] = table ? getComputedStyle( table.querySelector( 'tbody td' ) ).display : null;
		return out;
	}, { sel, LOOK, SIZE } );
}

( async () => {
	clearLog();
	const browser = await launch();
	const page = await browser.newPage( { viewport: { width: 1280, height: 900 } } );
	const errors = collectConsoleErrors( page );
	const temp = [];
	try {
		const content = php( FIXTURE );
		const post = create( 'post', 'статья', content );
		const question = create( 'question', 'ответ', content, "update_post_meta( $id, 'trust_question', 'Текст вопроса.' ); update_post_meta( $id, 'trust_asker', 'Тест' );" );
		const doc = create( 'page', 'документ', content, "update_post_meta( $id, '_wp_page_template', 'templates/document.php' );" );
		const textBlock = create( 'page', 'блок с текстом', php( wp( 'eval', `echo Trust\\Blocks::serialize( 'text', array(), ${ php( FIXTURE ) } );` ) ) );
		const loose = create( 'page', 'текст на странице', php( wp( 'eval', `echo Trust\\Blocks::serialize( 'cta', array() );` ) + '\n\n' + FIXTURE ) );
		const caseId = create( 'case', 'кейс', content );
		temp.push( post, question, doc, textBlock, loose, caseId );

		const PLACES = [
			{ name: 'Статья (эталон)', id: post, sel: '.post-text' },
			{ name: 'Ответ на вопрос', id: question, sel: '.answer-text' },
			{ name: 'Документ', id: doc, sel: '.doc-content', set: 'compact', page: true },
			{ name: '«Блок с текстом»', id: textBlock, sel: '.b-text__body', set: 'section', page: true },
			{ name: 'Текст на обычной странице', id: loose, sel: 'main section.b-text > .b-text__body', set: 'section', page: true },
			{ name: 'Текст в кейсе', id: caseId, sel: '.case-main > .prose' },
		];

		// ===== Разметка: обёртки, класс .prose, термин в таблице, подключение стилей =====
		await page.goto( `${ URL }/?page_id=${ loose }`, { waitUntil: 'networkidle' } );
		const looseInfo = await page.evaluate( () => {
			const main = document.querySelector( 'main' );
			const sections = [ ...main.querySelectorAll( ':scope section.b-text' ) ];
			return {
				wrapped: sections.length,
				classes: sections[ 0 ] ? sections[ 0 ].className + ' | ' + sections[ 0 ].firstElementChild.className : '',
				afterCta: !! main.querySelector( '.b-cta ~ section.b-text' ),
				bare: [ ...main.querySelectorAll( ':scope > p, :scope > h2, :scope > ul, :scope > figure' ) ].length,
				css: !! document.querySelector( 'link#trust-content-css' ),
			};
		} );
		check( 'Текст прямо на странице (без «Блока с текстом») — разметкой «Блока с текстом» (.b-text, .prose--section), после блока темы; стили текста подключены',
			1 === looseInfo.wrapped && 'b-text trust-bg-white | b-text__body prose prose--section' === looseInfo.classes && looseInfo.afterCta && 0 === looseInfo.bare && looseInfo.css, JSON.stringify( looseInfo ) );

		await page.goto( `${ URL }/?p=${ caseId }`, { waitUntil: 'networkidle' } );
		const caseInfo = await page.evaluate( () => ( {
			column: document.querySelectorAll( '.case-main > .prose' ).length,
			bare: document.querySelectorAll( '.case-main > p, .case-main > h2' ).length,
			css: !! document.querySelector( 'link#trust-content-css' ),
		} ) );
		check( 'Текст в кейсе — колонкой .prose, стили текста подключены', 1 === caseInfo.column && 0 === caseInfo.bare && caseInfo.css, JSON.stringify( caseInfo ) );

		await page.goto( `${ URL }/?p=${ post }`, { waitUntil: 'networkidle' } );
		const terms = await page.evaluate( () => [ ...document.querySelectorAll( '.post-text tbody th' ) ].map( ( th ) => th.textContent + ':' + th.className + ':' + th.getAttribute( 'scope' ) ) );
		check( 'Таблица «Первая колонка — заголовки строк»: <th scope="row">; одно слово — термин (is-term), фраза — без него',
			'Disallow:is-term:row|Строка с фразой::row' === terms.join( '|' ), JSON.stringify( terms ) );

		const plain = await page.evaluate( async ( url ) => {
			const html = await ( await fetch( url ) ).text();
			return html.includes( 'id="trust-content-css"' );
		}, `${ URL }/kontakty/` );
		check( 'Страница без текста вне блоков (Контакты) — без файла стилей текста', ! plain, String( plain ) );

		// ===== Вид элементов: как в статье =====
		for ( const width of [ 1280, 390 ] ) {
			await page.setViewportSize( { width, height: 900 } );
			const snaps = {};
			for ( const place of PLACES ) {
				await page.goto( `${ URL }/?${ place.page ? 'page_id' : 'p' }=${ place.id }`, { waitUntil: 'networkidle' } );
				snaps[ place.name ] = await snapshot( page, place.sel );
			}
			const base = snaps[ PLACES[ 0 ].name ];
			check( `${ width }px: в статье найдены все элементы набора`, base && Object.entries( base ).every( ( [ key, v ] ) => '@cards' === key || null !== v || ( 'figure' === key || 'img' === key || 'figcaption' === key ) && ! image ),
				base ? Object.keys( base ).filter( ( k ) => null === base[ k ] ).join( ', ' ) : 'нет текста статьи' );
			for ( const place of PLACES.slice( 1 ) ) {
				const snap = snaps[ place.name ];
				const diffs = [];
				if ( ! snap ) {
					check( `${ width }px: ${ place.name } — элементы текста как в статье`, false, `нет контейнера ${ place.sel }` );
					continue;
				}
				const sameCards = snap[ '@cards' ] === base[ '@cards' ];
				for ( const [ key, props ] of Object.entries( base ) ) {
					if ( '@cards' === key || ! props ) {
						continue;
					}
					if ( ! snap[ key ] ) {
						diffs.push( `${ key }: нет` );
						continue;
					}
					// Таблица в узкой колонке может быть карточками, а в статье — таблицей (и наоборот):
					// размеры ячеек сравниваются только в одном виде.
					const tablePart = /^(td|thead th|th\.is-term|th phrase|td code|td::before|table caption)/.test( key );
					for ( const prop of LOOK.concat( SIZE ) ) {
						const size = SIZE.includes( prop ) || 'white-space' === prop;
						if ( size && 'compact' === place.set ) {
							continue;
						}
						if ( size && 'section' === place.set && 'h2' === key ) {
							continue;
						}
						if ( tablePart && ! sameCards && ( size || 'content' === prop ) ) {
							continue;
						}
						// Ширина и высота — только у маркеров, значков и рамок (у текста зависят от колонки).
						if ( ( 'width' === prop || 'height' === prop ) && ! /::before$/.test( key ) ) {
							continue;
						}
						if ( snap[ key ][ prop ] !== props[ prop ] ) {
							diffs.push( `${ key } ${ prop }: ${ snap[ key ][ prop ] } ≠ ${ props[ prop ] }` );
						}
					}
				}
				check( `${ width }px: ${ place.name } — элементы текста как в статье${ place.set ? ` (размеры — набор .prose--${ place.set })` : '' }`, 0 === diffs.length, diffs.slice( 0, 8 ).join( ' | ' ) );
			}

			// Согласованные наборы размеров.
			const docSnap = snaps[ 'Документ' ];
			const sec = snaps[ '«Блок с текстом»' ];
			if ( docSnap && sec ) {
				const want = 1280 === width ? [ '16px', '24px', '19px', '36px', '24px' ] : [ '16px', '20px', '19px', '26px', '24px' ];
				const got = [ docSnap.p[ 'font-size' ], docSnap.h2[ 'font-size' ], docSnap.h3[ 'font-size' ], sec.h2[ 'font-size' ], sec.h2[ 'margin-bottom' ] ];
				check( `${ width }px: документ — текст 16 px, H2 ${ want[ 1 ] }, H3 19 px (.prose--compact); «Блок с текстом» — H2 ${ want[ 3 ] }, отступ 24 px (.prose--section)`,
					JSON.stringify( got ) === JSON.stringify( want ), JSON.stringify( got ) );
			}
		}
		check( 'Консоль браузера без ошибок', 0 === errors.length, errors.join( ' | ' ) );
	} finally {
		if ( temp.length ) {
			wp( 'eval', `foreach ( array( ${ temp.join( ',' ) } ) as $id ) { wp_delete_post( $id, true ); }` );
		}
	}
	checkLog();
	await browser.close();
	finish();
} )().catch( ( e ) => {
	console.error( e );
	process.exit( 1 );
} );
