/**
 * Тест шага 8.1, этап 3 — «Поведение включается по самому элементу, а не по списку страниц».
 *
 * Запуск: node wp-theme/tests/behavior.js
 *
 * В пять мест — статья, ответ на вопрос, кейс, документ, обычная страница — ставятся картинка и
 * таблица из редактора (блоки ядра) и по ДВЕ одинаковые копии блоков со скриптами (одинаковые
 * данные — одинаковый id блока у SCF). Проверки:
 * — на странице нет повторяющихся id; ссылки элементов блока (aria-controls, aria-labelledby,
 *   aria-describedby, label for, form, data-success, data-trust-modal) ведут внутрь своей копии;
 * — после загрузки обе копии в одинаковом состоянии (выбранные варианты, раскрытое, скрытое):
 *   например, переключатели двух калькуляторов не сливаются в одну группу;
 * — картинка текста открывается на весь экран в любом месте (скрипт подключает сама картинка),
 *   картинки внутри блоков темы — нет (у них своё поведение);
 * — кнопка второй копии меняет только вторую копию: «Вопрос-ответ», «Что включает услуга»,
 *   вакансии, «Этапы работы», шаг калькулятора, карусель кейсов,
 *   «Написать руководителю», «Видео»; пустая форма второй копии показывает ошибки у себя
 *   («Расскажите о задаче», «Заявка на аудит», короткий бриф, «Оставьте отзыв»); «Картинка»
 *   открывается на весь экран;
 * — на телефоне (390 px) таблица текста — карточки с подписями колонок, в колонке статьи на
 *   компьютере — таблица; прокрутки вбок нет;
 * — консоль браузера и журнал ошибок пусты.
 */

const { launch, URL, check, finish, clearLog, checkLog, collectConsoleErrors, wp } = require( './lib' );

const MARK = 'Тест 8.1 поведение';
const php = ( s ) => "'" + s.replace( /\\/g, '\\\\' ).replace( /'/g, "\\'" ) + "'";

/**
 * Блоки по две копии и действие во второй копии: селектор того, что нажать (n — какой по счёту),
 * или форма — нажать «Отправить» пустой.
 */
const ACTIONS = {
	faq: { click: '.b-faq__toggle' },
	'service-includes': { click: '.b-includes__toggle' },
	vacancies: { click: '.b-vac__toggle' },
	stages: { click: '.b-stages__card', n: 1 },
	calculator: { click: '[data-calc-next]' },
	'cases-carousel': { click: '[data-carousel-next]' },
	'leader-word': { click: '.b-leader__btn' },
	video: { click: '[data-video-play]' },
	image: { click: 'a[data-trust-lightbox]', lightbox: true },
	'contact-form': { submit: true },
	problems: { submit: true },
	'brief-quick': { submit: true },
	'review-form': { submit: true },
};
// Остальные блоки со скриптами — две копии без нажатий: id и ссылки внутри своей копии.
const STATIC = [ 'case-results', 'contact-swipe', 'requisites', 'reviews-list', 'team-grid', 'certificates', 'letters', 'office-map', 'brief', 'resume-form' ];
const NAMES = [ ...Object.keys( ACTIONS ), ...STATIC ];

/** Картинка и таблица из редактора (у таблицы — шапка: подписи карточек на телефоне). */
function coreBlocks( img, src ) {
	return `<!-- wp:paragraph --><p>Текст места.</p><!-- /wp:paragraph -->

<!-- wp:image {"id":${ img }} --><figure class="wp-block-image"><img src="${ src }" alt="Картинка текста" class="wp-image-${ img }"/><figcaption class="wp-element-caption">Подпись картинки</figcaption></figure><!-- /wp:image -->

<!-- wp:table --><figure class="wp-block-table"><table><thead><tr><th>Параметр</th><th>Значение</th><th>Срок</th></tr></thead><tbody><tr><td>Аудит</td><td>Технический</td><td>5 дней</td></tr><tr><td>Отчёт</td><td>PDF</td><td>1 день</td></tr></tbody></table></figure><!-- /wp:table -->`;
}

/**
 * Разметка: по две копии каждого блока, перед каждой — абзац «Перед блоком <имя> <копия>.».
 *
 * @return {string} Разметка блоков.
 */
function markup() {
	return wp( 'eval', `$out = array();
		$img = (int) current( get_posts( array( 'post_type' => 'attachment', 'post_mime_type' => 'image', 'numberposts' => 1, 'fields' => 'ids' ) ) );
		$slide = array( 'image' => $img, 'alt' => 'Слайд', 'title' => 'Заголовок слайда', 'text' => 'Текст слайда.' );
		$data = array(
			'image'          => array( 'image' => $img ),
			'video'          => array( 'poster' => $img ),
			'cases-carousel' => array( 'slides' => array( $slide, $slide, $slide ) ),
		);
		foreach ( explode( ',', ${ php( NAMES.join( ',' ) ) } ) as $n ) {
			$f = TRUST_DIR . '/blocks/' . $n . '/example.php';
			$v = array_merge( is_readable( $f ) ? require $f : array(), $data[ $n ] ?? array() );
			unset( $v['inner_blocks'] );
			$block = Trust\\Blocks::serialize( $n, $v );
			foreach ( array( 1, 2 ) as $copy ) {
				$out[] = '<!-- wp:paragraph --><p>Перед блоком ' . $n . ' ' . $copy . '.</p><!-- /wp:paragraph -->';
				$out[] = $block;
			}
		}
		$out[] = '<!-- wp:paragraph --><p>Последний абзац.</p><!-- /wp:paragraph -->';
		echo implode( "\\n\\n", $out );` );
}

/** Создаёт опубликованную запись: ID. extra — PHP после вставки ($id). */
function create( type, title, content, extra = '' ) {
	return Number( wp( 'eval', `$id = wp_insert_post( wp_slash( array( 'post_type' => '${ type }', 'post_status' => 'publish', 'post_title' => '${ MARK } ${ title }', 'post_content' => ${ php( content ) } ) ) ); ${ extra } echo $id;` ) );
}

/**
 * Помечает копии блоков атрибутом data-test-copy="<имя>-<копия>" (блок — следующий элемент после
 * абзаца «Перед блоком …»; на странице и в кейсе абзац — в обёртке текста, тогда следующий за ней)
 * и возвращает повторяющиеся id и ссылки, ведущие за пределы своей копии.
 */
function mark() {
	const roots = [];
	document.querySelectorAll( 'main p' ).forEach( ( p ) => {
		const m = /^Перед блоком ([a-z-]+) ([12])\.$/.exec( p.textContent.trim() );
		if ( ! m ) {
			return;
		}
		let a = p;
		while ( ! a.nextElementSibling && a.parentElement && ! a.parentElement.matches( '.text-place, main' ) ) {
			a = a.parentElement;
		}
		const root = a.nextElementSibling;
		if ( root && ! ( 'P' === root.tagName && /^(Перед блоком|Последний абзац)/.test( root.textContent.trim() ) ) ) {
			root.dataset.testCopy = `${ m[ 1 ] }-${ m[ 2 ] }`;
			roots.push( root );
		}
	} );
	const seen = {};
	document.querySelectorAll( '[id]' ).forEach( ( el ) => {
		seen[ el.id ] = ( seen[ el.id ] || 0 ) + 1;
	} );
	const dup = Object.keys( seen ).filter( ( id ) => seen[ id ] > 1 );
	const ATTRS = [ 'aria-controls', 'aria-labelledby', 'aria-describedby', 'for', 'form', 'data-success', 'data-trust-modal' ];
	const outside = [];
	roots.forEach( ( root ) => {
		root.querySelectorAll( ATTRS.map( ( a ) => `[${ a }]` ).join( ',' ) ).forEach( ( el ) => {
			ATTRS.forEach( ( attr ) => {
				( el.getAttribute( attr ) || '' ).split( /\s+/ ).filter( Boolean ).forEach( ( id ) => {
					const target = document.getElementById( id );
					if ( ! target || ! root.contains( target ) ) {
						outside.push( `${ root.dataset.testCopy }: ${ attr }="${ id }" ${ target ? 'вне копии' : 'нет элемента' }` );
					}
				} );
			} );
		} );
	} );
	return { copies: roots.map( ( r ) => r.dataset.testCopy ), dup, outside };
}

/** Состояние копии: раскрыто/выбрано/скрыто/ошибки/отмечено и классы состояний. */
function snap( name ) {
	const root = document.querySelector( `[data-test-copy="${ name }"]` );
	if ( ! root ) {
		return null;
	}
	return [ root, ...root.querySelectorAll( '*' ) ].map( ( el ) => [
		el.getAttribute( 'aria-expanded' ),
		el.getAttribute( 'aria-selected' ),
		el.getAttribute( 'aria-invalid' ),
		el.hidden ? 'h' : '',
		el.open ? 'o' : '',
		el.checked ? 'c' : '',
		[ ...el.classList ].filter( ( c ) => /^is-(open|active|playing)$/.test( c ) ).join( '.' ),
	].join( '|' ) ).join( ';' );
}

( async () => {
	clearLog();
	const browser = await launch();
	const temp = [];
	try {
		const img = Number( wp( 'eval', "echo (int) current( get_posts( array( 'post_type' => 'attachment', 'post_mime_type' => 'image', 'numberposts' => 1, 'fields' => 'ids' ) ) );" ) );
		const src = wp( 'eval', `echo wp_get_attachment_url( ${ img } );` );
		const all = coreBlocks( img, src ) + '\n\n' + markup();
		const h2 = ( t ) => `<!-- wp:heading --><h2 class="wp-block-heading">${ t }</h2><!-- /wp:heading -->\n\n`;
		const post = create( 'post', 'статья', all );
		const question = create( 'question', 'ответ', all, "update_post_meta( $id, 'trust_question', 'Текст вопроса.' ); update_post_meta( $id, 'trust_asker', 'Тест' );" );
		const caseId = create( 'case', 'кейс', all );
		const doc = create( 'page', 'документ', h2( 'Первый раздел' ) + h2( 'Второй раздел' ) + all, "update_post_meta( $id, '_wp_page_template', 'templates/document.php' );" );
		const pageId = create( 'page', 'страница', all );
		temp.push( post, question, caseId, doc, pageId );

		const PLACES = [
			{ name: 'Статья', url: `/?p=${ post }` },
			{ name: 'Ответ', url: `/?p=${ question }` },
			{ name: 'Кейс', url: `/?p=${ caseId }` },
			{ name: 'Документ', url: `/?page_id=${ doc }` },
			{ name: 'Страница', url: `/?page_id=${ pageId }` },
		];
		const errors = [];

		for ( const place of PLACES ) {
			// ===== Компьютер: id, ссылки, картинки, нажатия во второй копии =====
			const page = await browser.newPage( { viewport: { width: 1280, height: 900 } } );
			errors.push( ...collectConsoleErrors( page ) );
			// Видео с YouTube и карты — без выхода в интернет: пустой ответ вместо внешних адресов.
			await page.route( ( u ) => ! u.href.startsWith( URL ), ( route ) => route.fulfill( { status: 200, contentType: 'text/html', body: '' } ) );
			await page.goto( URL + place.url, { waitUntil: 'networkidle' } );
			const m = await page.evaluate( mark );
			const missing = NAMES.flatMap( ( n ) => [ `${ n }-1`, `${ n }-2` ] ).filter( ( c ) => ! m.copies.includes( c ) );
			check( `${ place.name }: обе копии каждого блока на месте`, 0 === missing.length, missing.join( ', ' ) );
			check( `${ place.name }: id на странице не повторяются (у второй копии блока — свои)`, 0 === m.dup.length, m.dup.slice( 0, 8 ).join( ', ' ) );
			check( `${ place.name }: ссылки элементов блока (aria-controls, for, form, data-success…) — внутри своей копии`, 0 === m.outside.length, m.outside.slice( 0, 8 ).join( ' | ' ) );
			const differ = [];
			for ( const name of NAMES ) {
				if ( await page.evaluate( snap, `${ name }-1` ) !== await page.evaluate( snap, `${ name }-2` ) ) {
					differ.push( name );
				}
			}
			check( `${ place.name }: после загрузки обе копии в одинаковом состоянии (выбранное, раскрытое, скрытое)`, 0 === differ.length, differ.join( ', ' ) );

			// Картинка текста — на весь экран; картинки блоков — нет.
			const zoom = await page.evaluate( () => ( {
				text: [ ...document.querySelectorAll( 'img.is-zoomable' ) ].filter( ( i ) => ! i.closest( '[data-test-copy]' ) ).length,
				inBlocks: [ ...document.querySelectorAll( '[data-test-copy] img.is-zoomable' ) ].map( ( i ) => i.closest( '[data-test-copy]' ).dataset.testCopy ),
			} ) );
			await page.locator( 'main img.is-zoomable' ).first().click();
			const opened = await page.evaluate( () => {
				const d = document.querySelector( 'dialog.lightbox[open]' );
				return d ? d.querySelector( '.lightbox__caption' ).textContent.trim() : null;
			} );
			await page.keyboard.press( 'Escape' );
			check( `${ place.name }: картинка текста открывается на весь экран (с подписью), картинки внутри блоков — нет`,
				1 === zoom.text && 0 === zoom.inBlocks.length && 'Подпись картинки' === opened, JSON.stringify( { ...zoom, opened } ) );

			const wrong = [];
			for ( const [ name, act ] of Object.entries( ACTIONS ) ) {
				const before1 = await page.evaluate( snap, `${ name }-1` );
				const before2 = await page.evaluate( snap, `${ name }-2` );
				if ( null === before1 || null === before2 ) {
					continue; // Нет копии — уже в проверке «обе копии на месте».
				}
				const copy = page.locator( `[data-test-copy="${ name }-2"]` );
				const target = act.submit ? copy.locator( 'button[type="submit"]' ).first() : copy.locator( act.click ).nth( act.n || 0 );
				if ( ! await target.count() ) {
					wrong.push( `${ name }: нечего нажать` );
					continue;
				}
				await target.scrollIntoViewIfNeeded();
				await target.click();
				await page.waitForTimeout( 150 );
				const after1 = await page.evaluate( snap, `${ name }-1` );
				const after2 = await page.evaluate( snap, `${ name }-2` );
				const box = act.lightbox ? await page.evaluate( () => !! document.querySelector( 'dialog.lightbox[open]' ) ) : null;
				if ( after1 !== before1 ) {
					wrong.push( `${ name }: изменилась первая копия` );
				}
				if ( act.lightbox ? ! box : after2 === before2 ) {
					wrong.push( `${ name }: вторая копия не ответила` );
				}
				// Окна (весь экран, «Написать руководителю») — закрыть.
				await page.keyboard.press( 'Escape' );
				await page.waitForTimeout( 100 );
			}
			check( `${ place.name }: кнопки и формы второй копии меняют только её (${ Object.keys( ACTIONS ).length } блоков)`, 0 === wrong.length, wrong.join( ' | ' ) );
			const wide = await page.evaluate( () => {
				const td = document.querySelector( 'main .wp-block-table td[data-label]' );
				return td ? getComputedStyle( td, '::before' ).content : 'нет таблицы';
			} );
			if ( 'Страница' !== place.name ) {
				check( `${ place.name }, 1280 px: таблица текста — таблица (подписей колонок в ячейках нет)`, 'none' === wide || 'normal' === wide, wide );
			}
			await page.close();

			// ===== Телефон: таблица-карточки, прокрутки вбок нет =====
			const phone = await browser.newPage( { viewport: { width: 390, height: 844 } } );
			errors.push( ...collectConsoleErrors( phone ) );
			await phone.route( ( u ) => ! u.href.startsWith( URL ), ( route ) => route.fulfill( { status: 200, contentType: 'text/html', body: '' } ) );
			await phone.goto( URL + place.url, { waitUntil: 'networkidle' } );
			const card = await phone.evaluate( () => {
				const tds = [ ...document.querySelectorAll( 'main .wp-block-table tbody tr:first-child td' ) ];
				return {
					labels: tds.map( ( td ) => getComputedStyle( td, '::before' ).content ),
					display: tds.map( ( td ) => getComputedStyle( td ).display ),
					scroll: document.documentElement.scrollWidth - document.documentElement.clientWidth,
				};
			} );
			check( `${ place.name }, 390 px: таблица текста — карточки с подписями колонок, прокрутки вбок нет`,
				'"Значение"' === card.labels[ 1 ] && '"Срок"' === card.labels[ 2 ] && card.display.every( ( d ) => 'block' === d ) && card.scroll <= 0, JSON.stringify( card ) );
			await phone.close();
		}
		check( 'Консоль браузера без ошибок', 0 === errors.length, errors.slice( 0, 3 ).join( ' | ' ) );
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
