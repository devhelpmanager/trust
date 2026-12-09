/**
 * Импорт готового материала (Trust\Import): «Загрузить готовый материал» в админке, файл .md по
 * инструкции для Claude (import/instrukciya.md) и шаблоны статьи, услуги и ответа.
 *
 * Запуск: node wp-theme/tests/import.js (стенд запущен, демо-контент импортирован).
 *
 * Проверяет: инструкция и шаблоны совпадают со сборкой из блоков; пункт меню — только у
 * администратора; каждый шаблон проходит проверку целиком; статья через админку (ZIP с папками и
 * мусором macOS): экран проверки, рубрика, теги, автор, публикация — и на сайте текст ровно как в
 * файле (кавычки, тире, ё, неразрывный пробел, &, <, оформление), title и description, анонс,
 * обложка, картинки WebP, SVG без скриптов, файл для скачивания, блоки без ошибок в редакторе;
 * повторная загрузка — отказ (адрес занят), ничего не создано; файл с ошибками — список ошибок
 * со строками, ничего не создано; откат загруженных файлов, если запись не создалась; услуга
 * (родитель, отложенная публикация, первый экран) и ответ (вопрос, кто спросил, кто отвечает,
 * тема, теги, черновик) — командой wp trust import run. Тест удаляет всё, что создал.
 */

const fs = require( 'fs' );
const os = require( 'os' );
const path = require( 'path' );
const { launch, URL, THEME, check, finish, clearLog, checkLog, collectConsoleErrors, login, wp, ensureUser } = require( './lib' );

const MARK = 'ТестИмпорт';
const FIXTURE = path.join( __dirname, 'fixtures', 'trust-test-import.php' );
const fx = ( ...args ) => wp( 'eval-file', FIXTURE, ...args );
const php = ( code ) => wp( 'eval', code );
const counts = () => JSON.parse( fx( 'counts' ) );
const NBSP = ' ';

const P1 = [ `Абзац с «ёлочками», "лапками", тире — и дефис-слово, ёжик, неразрывный${ NBSP }пробел, & амперсанд, <тег>, Wordpress, (c), -- и ... :) 2 * 3 = 6.`, 'Перенос строки внутри абзаца.' ];
const ARTICLE = [
	'---',
	'type: article',
	`title: ${ MARK }: SEO title «ёлочки» & "лапки"`,
	'description: Описание для поиска — с тире и ё.',
	'excerpt: Анонс статьи: вводный абзац «как есть».',
	'cover: oblozhka-importa.jpg',
	'cover_alt: Обложка импорта',
	'---',
	'',
	`# ${ MARK } статья: «Проверка» — текст как есть`,
	'',
	...P1,
	'',
	'Оформление: **жирный**, *курсив*, [ссылка](/blog/) и `код *как есть*`. Знак \\* и \\_ остаются.',
	'',
	'1\\. Абзац с числом в начале, не список.',
	'',
	'## Раздел импорта',
	'',
	'- Пункт один',
	'- Пункт два',
	'  - Вложенный',
	'',
	'1. **Шаг** Описание шага',
	'2. **Второй** Ещё шаг',
	'',
	'> Цитата импорта',
	'',
	'::: important',
	'Важная мысль импорта.',
	':::',
	'',
	'::: table',
	'{"caption": "Подпись таблицы импорта", "row_headers": true}',
	'| Параметр | Значение |',
	'|---|---|',
	'| a \\| b | «в» |',
	':::',
	'',
	'![Схема импорта](skhema-importa.png "Подпись схемы")',
	'',
	'![](risunok-importa.svg)',
	'',
	'![](foto-bez-opisaniya.jpg)',
	'',
	'::: file',
	'{"file": "prajs-importa.pdf", "text": "Прайс-лист импорта"}',
	':::',
	'',
	'::: faq',
	'{"title": "Вопросы импорта", "questions": [{"question": "Вопрос «один»?", "answer": "Ответ **жирный**.\\n\\nВторой абзац."}]}',
	':::',
	'',
	'::: quote',
	'{"text": "Цитата эксперта импорта.", "source": "manual", "name": "Имя Импорт", "role": "Роль"}',
	':::',
	'',
	'Последний абзац.',
	'',
].join( '\n' );

/** Блоки записи в редакторе: число и неверные. */
async function editorBlocks( page, id ) {
	await page.goto( `${ URL }/wp-admin/post.php?post=${ id }&action=edit`, { waitUntil: 'domcontentloaded' } );
	await page.waitForFunction( () => window.wp && wp.data && wp.data.select( 'core/block-editor' ).getBlocks().length > 0, null, { timeout: 90000 } );
	await page.waitForTimeout( 1500 );
	return page.evaluate( () => {
		const walk = ( blocks ) => blocks.flatMap( ( b ) => [ b, ...walk( b.innerBlocks ) ] );
		const all = walk( wp.data.select( 'core/block-editor' ).getBlocks() );
		return { total: all.length, invalid: all.filter( ( b ) => ! b.isValid ).map( ( b ) => b.name ) };
	} );
}

( async () => {
	clearLog();
	const tmp = fs.mkdtempSync( path.join( os.tmpdir(), 'trust-import-' ) );
	const created = [];
	const browser = await launch();
	const page = await browser.newPage( { viewport: { width: 1280, height: 900 } } );
	const errors = collectConsoleErrors( page );
	const before = counts();

	try {
		// ===== Инструкция и шаблоны =====
		const docs = JSON.parse( php( "$o = array(); foreach ( Trust\\Import\\Docs::build() as $f => $t ) { $o[ $f ] = is_file( TRUST_DIR . '/import/' . $f ) && md5( $t ) === md5_file( TRUST_DIR . '/import/' . $f ); } echo wp_json_encode( $o );" ) );
		check( 'Инструкция и три шаблона в теме совпадают со сборкой из полей блоков (wp trust import docs)', 4 === Object.keys( docs ).length && Object.values( docs ).every( Boolean ), JSON.stringify( docs ) );
		const instruction = fs.readFileSync( path.join( THEME, 'import', 'instrukciya.md' ), 'utf8' );
		const blocks = JSON.parse( php( "echo wp_json_encode( array_values( array_unique( array_merge( Trust\\Import\\Converter::theme_blocks( 'article' ), Trust\\Import\\Converter::theme_blocks( 'service' ), Trust\\Import\\Converter::theme_blocks( 'answer' ) ) ) ) );" ) );
		const missing = blocks.filter( ( b ) => ! instruction.includes( '### `' + b + '`' ) );
		check( 'Инструкция: правило «текст не меняется», формат файла, текст, все блоки трёх типов в справочнике, иконки',
			/Главное правило: текст не меняется/.test( instruction ) && /## 4\. Устройство файла/.test( instruction ) && /## 9\. Иконки/.test( instruction ) && 0 === missing.length && blocks.length > 50, missing.join( ', ' ) );

		for ( const [ type, file ] of [ [ 'article', 'shablon-statya.md' ], [ 'service', 'shablon-usluga.md' ], [ 'answer', 'shablon-otvet.md' ] ] ) {
			const dir = path.join( tmp, type );
			const names = JSON.parse( fx( 'files', path.join( THEME, 'import', file ), dir ) );
			const text = fs.readFileSync( path.join( THEME, 'import', file ), 'utf8' );
			const mine = JSON.parse( php( `echo wp_json_encode( Trust\\Import\\Converter::theme_blocks( '${ type }' ) );` ) );
			const absent = mine.filter( ( b ) => ! text.includes( '::: ' + b + '\n' ) );
			let out = '';
			try {
				out = wp( 'trust', 'import', 'check', path.join( THEME, 'import', file ), ...names.map( ( n ) => path.join( dir, n ) ) );
			} catch ( e ) {
				out = ( e.stdout || '' ) + ( e.stderr || '' );
			}
			check( `Шаблон ${ file }: все блоки типа «${ type }» с примерами, проверка — без ошибок`, 0 === absent.length && /Ошибок нет/.test( out ), absent.join( ', ' ) + ' ' + out.split( '\n' ).filter( ( l ) => /Ошибка/.test( l ) ).slice( 0, 3 ).join( ' | ' ) );
		}

		// ===== Доступ =====
		ensureUser( 'trust-editor', 'editor' );
		await login( page, 'trust-editor', 'trust-editor' );
		const denied = await page.goto( `${ URL }/wp-admin/admin.php?page=trust-import` );
		const editorMenu = await page.locator( '#adminmenu a[href*="trust-import"]' ).count();
		check( 'Редактор не видит «Загрузить готовый материал» и не может открыть страницу', 0 === editorMenu && ( 403 === denied.status() || /not allowed|недостаточно/i.test( await page.content() ) ), String( denied.status() ) );
		errors.length = 0; // Ответ 403 закрытой страницы — ожидаемый.


		// ===== Статья через админку =====
		const art = path.join( tmp, 'statya' );
		fs.mkdirSync( art );
		fs.writeFileSync( path.join( art, 'material.md' ), ARTICLE );
		fx( 'files', path.join( art, 'material.md' ), art );
		const zip = path.join( tmp, 'material.zip' );
		fx( 'zip', art, zip );

		await login( page );
		await page.goto( `${ URL }/wp-admin/admin.php?page=trust-import`, { waitUntil: 'domcontentloaded' } );
		const start = await page.evaluate( () => ( {
			menu: [ ...document.querySelectorAll( '#adminmenu a' ) ].some( ( a ) => 'Загрузить готовый материал' === a.textContent.trim() ),
			docs: [ ...document.querySelectorAll( '.trust-import__docs a' ) ].map( ( a ) => a.getAttribute( 'href' ).split( '/' ).pop() ),
		} ) );
		check( 'Пункт меню «Загрузить готовый материал»; на странице — ссылки на инструкцию и три шаблона',
			start.menu && JSON.stringify( start.docs ) === JSON.stringify( [ 'instrukciya.md', 'shablon-statya.md', 'shablon-usluga.md', 'shablon-otvet.md' ] ), JSON.stringify( start ) );
		const docOk = await ( await fetch( `${ URL }/wp-content/themes/trust/import/instrukciya.md` ) ).text();
		check( 'Инструкция скачивается по ссылке', docOk === instruction );

		await page.setInputFiles( '#trust-import-file', zip );
		await Promise.all( [ page.waitForNavigation(), page.getByRole( 'button', { name: 'Проверить' } ).click() ] );
		const review = await page.evaluate( () => Object.fromEntries( [ ...document.querySelectorAll( '.trust-import__report tr' ) ].map( ( r ) => [ r.querySelector( 'th' ).textContent.trim(), r.querySelector( 'td' ).textContent.trim() ] ) ) );
		check( 'Экран проверки: тип, H1, адрес транслитом, SEO title, description, анонс, обложка, блоки, файлы (alt из имени файла)',
			'Статья блога' === review[ 'Тип' ] && review.H1 === `${ MARK } статья: «Проверка» — текст как есть` && /^testimport-statya-proverka-tekst-kak-est$/.test( review[ 'Адрес' ] ) &&
			review[ 'SEO title' ].includes( '«ёлочки» & "лапки"' ) && review[ 'Анонс' ].startsWith( 'Анонс статьи' ) && 'oblozhka-importa.jpg' === review[ 'Обложка' ] &&
			review[ 'Блоки' ].startsWith( 'p, p, p, h2, ul, ol, blockquote, important, table, img, img, img, file, faq, quote, p' ) && review[ 'Картинки и файлы' ].includes( 'foto-bez-opisaniya.jpg — foto bez opisaniya' ),
			JSON.stringify( review ) );
		await page.locator( '#trust-import-category' ).selectOption( { label: 'SEO' } );
		await page.locator( '#trust-import-tags' ).selectOption( [ { label: 'robots.txt' } ] );
		await page.locator( 'input[name=new_tags]' ).fill( `${ MARK } тег` );
		await page.locator( '#trust-import-author' ).selectOption( { label: 'author (author)' } );
		await Promise.all( [ page.waitForNavigation(), page.getByRole( 'button', { name: 'Создать' } ).click() ] );
		const id = Number( new globalThis.URL( page.url() ).searchParams.get( 'created' ) );
		created.push( id );
		const done = await page.evaluate( () => [ document.querySelector( '.notice-success' ) ? document.querySelector( '.notice-success' ).textContent.trim() : '', [ ...document.querySelectorAll( '.trust-import__links a' ) ].map( ( a ) => a.textContent.trim() ) ] );
		check( 'Создано: сообщение и ссылки «Открыть на сайте», «Редактировать», «Загрузить ещё»', id > 0 && done[ 0 ].startsWith( `Создано: «${ MARK } статья` ) && JSON.stringify( done[ 1 ] ) === JSON.stringify( [ 'Открыть на сайте', 'Редактировать', 'Загрузить ещё' ] ), JSON.stringify( done ) );

		const info = JSON.parse( php( `$p = get_post( ${ id } ); echo wp_json_encode( array( $p->post_status, $p->post_type, $p->post_name, get_the_category( ${ id } )[0]->name ?? '', wp_get_post_tags( ${ id }, array( 'fields' => 'names' ) ), get_userdata( $p->post_author )->user_login, get_post_meta( ${ id }, 'trust_seo_title', true ), get_post_meta( ${ id }, 'trust_seo_description', true ), $p->post_excerpt, get_post_mime_type( get_post_thumbnail_id( ${ id } ) ), get_post_meta( get_post_thumbnail_id( ${ id } ), '_wp_attachment_image_alt', true ) ) );` ) );
		check( 'Запись: опубликована, рубрика SEO, теги robots.txt и новый, автор, SEO title, description, анонс, обложка WebP с описанием',
			'publish' === info[ 0 ] && 'post' === info[ 1 ] && 'SEO' === info[ 3 ] && info[ 4 ].includes( 'robots.txt' ) && info[ 4 ].includes( `${ MARK } тег` ) && 'author' === info[ 5 ] &&
			info[ 6 ] === `${ MARK }: SEO title «ёлочки» & "лапки"` && 'Описание для поиска — с тире и ё.' === info[ 7 ] && 'Анонс статьи: вводный абзац «как есть».' === info[ 8 ] && 'image/webp' === info[ 9 ] && 'Обложка импорта' === info[ 10 ],
			JSON.stringify( info ) );

		await page.goto( `${ URL }/?p=${ id }`, { waitUntil: 'networkidle' } );
		const front = await page.evaluate( ( p1 ) => {
			const text = document.querySelector( '.post-text' );
			const ps = [ ...text.querySelectorAll( ':scope > p' ) ];
			const exact = ps.some( ( p ) => {
				const html = p.innerHTML.replace( /<br\s*\/?>/g, '\n' );
				const t = document.createElement( 'textarea' );
				t.innerHTML = html;
				return t.value === p1;
			} );
			const fmt = ps.find( ( p ) => p.textContent.startsWith( 'Оформление' ) );
			return {
				title: document.title,
				description: ( document.querySelector( 'meta[name="description"]' ) || {} ).content,
				h1: document.querySelector( 'h1' ).textContent.trim(),
				exact,
				fmt: fmt ? [ fmt.textContent, !! fmt.querySelector( 'strong' ), !! fmt.querySelector( 'em' ), fmt.querySelector( 'a' ) && fmt.querySelector( 'a' ).getAttribute( 'href' ), fmt.querySelector( 'code' ) && fmt.querySelector( 'code' ).textContent ] : null,
				number: ps.some( ( p ) => '1. Абзац с числом в начале, не список.' === p.textContent ),
				lists: [ text.querySelectorAll( 'ul li' ).length, text.querySelectorAll( 'ol > li' ).length ],
				quote: !! text.querySelector( 'blockquote' ),
				important: !! text.querySelector( '.is-style-important' ),
				table: [ text.querySelector( 'table th[scope="row"]' ) ? 'row' : '', ( text.querySelector( 'figure.wp-block-table figcaption' ) || {} ).textContent, ( [ ...text.querySelectorAll( 'table td, table th' ) ].map( ( c ) => c.textContent ) ).join( '|' ) ],
				imgs: [ ...text.querySelectorAll( 'figure.wp-block-image img' ) ].map( ( i ) => [ i.getAttribute( 'src' ).split( '/' ).pop(), i.alt, i.naturalWidth > 0 ] ),
				caption: ( text.querySelector( 'figure.wp-block-image figcaption' ) || {} ).textContent,
				file: text.querySelector( '.b-file a' ) ? [ text.querySelector( '.b-file a' ).getAttribute( 'href' ).split( '/' ).pop(), text.querySelector( '.b-file a' ).childNodes[ 0 ].textContent ] : null,
				faq: !! document.querySelector( '.b-faq' ) && document.querySelector( '.b-faq' ).textContent.includes( 'Вопрос «один»?' ),
				expert: !! document.querySelector( '.b-quote' ) && document.querySelector( '.b-quote' ).textContent.includes( 'Имя Импорт' ),
				intro: document.body.textContent.includes( 'Анонс статьи: вводный абзац «как есть».' ),
				cover: !! document.querySelector( '.post-text__cover img[src$=".webp"]' ),
			};
		}, P1.join( '\n' ) );
		check( 'Сайт: <title> — SEO title, meta description, H1 — из файла', front.title.startsWith( `${ MARK }: SEO title «ёлочки» & "лапки"` ) && 'Описание для поиска — с тире и ё.' === front.description && front.h1 === `${ MARK } статья: «Проверка» — текст как есть`, JSON.stringify( [ front.title, front.description, front.h1 ] ) );
		check( 'Сайт: текст ровно как в файле — кавычки, тире, ё, неразрывный пробел, &, <тег>, «Wordpress», (c), --, ..., :) не заменены; перенос строки сохранён', front.exact, P1.join( ' / ' ) );
		check( 'Сайт: оформление — жирный, курсив, ссылка, код; экранированные \\* и \\_ — знаками; «1\\.» — абзац, не список',
			front.fmt && 'Оформление: жирный, курсив, ссылка и код *как есть*. Знак * и _ остаются.' === front.fmt[ 0 ] && front.fmt[ 1 ] && front.fmt[ 2 ] && '/blog/' === front.fmt[ 3 ] && 'код *как есть*' === front.fmt[ 4 ] && front.number, JSON.stringify( front.fmt ) );
		check( 'Сайт: списки (с вложенным), шаги, цитата, «Важно», таблица с подписью и заголовками строк, «\\|» в ячейке',
			front.lists[ 0 ] >= 3 && 2 === front.lists[ 1 ] && front.quote && front.important && 'row' === front.table[ 0 ] && 'Подпись таблицы импорта' === front.table[ 1 ] && front.table[ 2 ].includes( 'a | b' ) && front.table[ 2 ].includes( '«в»' ),
			JSON.stringify( [ front.lists, front.table ] ) );
		check( 'Сайт: картинки — PNG и JPG в WebP, SVG как есть; описание из файла или из имени файла; подпись; все загружаются',
			3 === front.imgs.length && /^skhema-importa.*\.webp$/.test( front.imgs[ 0 ][ 0 ] ) && 'Схема импорта' === front.imgs[ 0 ][ 1 ] && /\.svg$/.test( front.imgs[ 1 ][ 0 ] ) && 'risunok importa' === front.imgs[ 1 ][ 1 ] &&
			/\.webp$/.test( front.imgs[ 2 ][ 0 ] ) && 'foto bez opisaniya' === front.imgs[ 2 ][ 1 ] && front.imgs.every( ( i ) => i[ 2 ] ) && 'Подпись схемы' === front.caption, JSON.stringify( front.imgs ) );
		check( 'Сайт: файл для скачивания, вопрос-ответ, цитата с автором, анонс и обложка', front.file && 'prajs-importa.pdf' === front.file[ 0 ] && 'Прайс-лист импорта' === front.file[ 1 ] && front.faq && front.expert && front.intro && front.cover, JSON.stringify( [ front.file, front.faq, front.expert, front.intro, front.cover ] ) );
		const svg = php( `$a = get_posts( array( 'post_type' => 'attachment', 'post_parent' => ${ id }, 'post_mime_type' => 'image/svg+xml', 'fields' => 'ids' ) ); echo $a ? file_get_contents( get_attached_file( $a[0] ) ) : '';` );
		check( 'SVG очищен: нет script, onload, onclick, javascript:, foreignObject; текст ссылки остался', '' !== svg && ! /script|onload|onclick|javascript:|foreignObject/i.test( svg ) && svg.includes( 'Схема' ), svg.slice( 0, 160 ) );
		const ed = await editorBlocks( page, id );
		check( 'Редактор: материал открывается, все блоки без ошибок («неожиданное содержимое»)', ed.total >= 18 && 0 === ed.invalid.length, JSON.stringify( ed ) );

		// ===== Повторная загрузка: адрес занят =====
		const mid = counts();
		let again = '';
		try {
			wp( 'trust', 'import', 'run', zip );
		} catch ( e ) {
			again = ( e.stderr || '' ) + ( e.stdout || '' );
		}
		const after = counts();
		check( 'Тот же материал ещё раз — отказ с причиной «адрес уже занят», ничего не создано', /уже занят/.test( again ) && JSON.stringify( mid ) === JSON.stringify( after ), again.split( '\n' )[ 0 ] );

		// ===== Ошибки =====
		const bad = path.join( tmp, 'oshibki.md' );
		fs.writeFileSync( bad, [
			'---',
			'type: answer',
			'cover: x.png',
			'---',
			'',
			'# Ответ с ошибками',
			'',
			'## Раздел H2 в ответе',
			'',
			'::: nesushchestvuyushchiy',
			'{}',
			':::',
			'',
			'::: faq',
			'{"title": "Без вопросов", "lishnee": 1,}',
			':::',
			'',
			'::: notice',
			'{"text": "Текст", "icon": "net-takoj-ikonki"}',
			':::',
			'',
			'![Нет файла](net-faila.png)',
			'',
			'Ссылка [сюда](javascript:alert(1)).',
		].join( '\n' ) );
		let report = '';
		try {
			wp( 'trust', 'import', 'check', bad );
		} catch ( e ) {
			report = ( e.stdout || '' ) + ( e.stderr || '' );
		}
		const expect = [ /строка 3: в шапке не может быть «cover»/, /строка 8: в ответе на вопрос разделы — «### …»/, /строка 10: неизвестный блок «nesushchestvuyushchiy»/, /строка 14: в блоке «faq» ошибка JSON/, /строка 18: notice: icon — нет варианта «net-takoj-ikonki»/, /строка 22: файла «net-faila\.png» нет в загрузке/, /строка 24: адрес ссылки «javascript:alert\(1\)/, /нет текста вопроса/, /нет «asker:»/ ];
		const missed = expect.filter( ( re ) => ! re.test( report ) ).map( String );
		check( 'Файл с ошибками: список ошибок с номерами строк (шапка, H2 в ответе, неизвестный блок, JSON, вариант выбора, нет файла, адрес ссылки, нет вопроса и спросившего)', 0 === missed.length, missed.join( ' ; ' ) + ' :: ' + report.split( '\n' ).slice( 0, 4 ).join( ' | ' ) );
		let refused = '';
		try {
			wp( 'trust', 'import', 'run', bad );
		} catch ( e ) {
			refused = e.stderr || '';
		}
		check( 'Файл с ошибками не создаёт ничего (без частичного импорта)', '' !== refused && JSON.stringify( counts() ) === JSON.stringify( after ) );

		// ===== Откат: запись не создалась — загруженные файлы удалены =====
		const rolled = JSON.parse( fx( 'rollback', path.join( THEME, 'import', 'shablon-statya.md' ), ...JSON.parse( fx( 'files', path.join( THEME, 'import', 'shablon-statya.md' ), path.join( tmp, 'article' ) ) ).map( ( n ) => path.join( tmp, 'article', n ) ) ) );
		check( 'Если запись не создалась, загруженные картинки и файлы удаляются', true === rolled[ 0 ] && JSON.stringify( counts() ) === JSON.stringify( after ), JSON.stringify( rolled ) );

		// ===== Пакет: два .md, нет .md =====
		const two = path.join( tmp, 'vtoroj.md' );
		fs.writeFileSync( two, '---\ntype: article\n---\n\n# Второй\n\nТекст.' );
		let pack = '';
		try {
			wp( 'trust', 'import', 'check', bad, two );
		} catch ( e ) {
			pack += e.stderr || '';
		}
		try {
			wp( 'trust', 'import', 'check', path.join( art, 'skhema-importa.png' ) );
		} catch ( e ) {
			pack += e.stderr || '';
		}
		check( 'Пакет: два файла .md или ни одного — понятная ошибка', /несколько файлов \.md/.test( pack ) && /нет файла материала/.test( pack ), pack.replace( /\n/g, ' | ' ) );

		// ===== Услуга: родитель, отложенная публикация =====
		const svcDir = path.join( tmp, 'service' );
		const svcFiles = JSON.parse( fx( 'files', path.join( THEME, 'import', 'shablon-usluga.md' ), svcDir ) ).map( ( n ) => path.join( svcDir, n ) );
		const svcMd = path.join( tmp, 'usluga.md' );
		fs.writeFileSync( svcMd, fs.readFileSync( path.join( THEME, 'import', 'shablon-usluga.md' ), 'utf8' ).replace( '# Название материала (H1)', `# ${ MARK } услуга` ) );
		const when = new Date( Date.now() + 3 * 86400000 ).toISOString().slice( 0, 10 ) + ' 10:30';
		const svc = Number( wp( 'trust', 'import', 'run', svcMd, ...svcFiles, '--parent=seo', '--status=future', `--date=${ when }`, '--porcelain' ) );
		created.push( svc );
		const s = JSON.parse( php( `$p = get_post( ${ svc } ); echo wp_json_encode( array( $p->post_status, $p->post_type, get_post( $p->post_parent )->post_name, get_page_template_slug( $p ), substr( $p->post_date, 0, 16 ), strpos( $p->post_content, '<!-- wp:trust/hero-service' ), get_page_uri( $p ) ) );` ) );
		check( 'Услуга: страница с шаблоном «Услуга», дочерняя для /seo/, отложенная на выбранное время, первый блок — первый экран',
			'future' === s[ 0 ] && 'page' === s[ 1 ] && 'seo' === s[ 2 ] && 'templates/service.php' === s[ 3 ] && when === s[ 4 ] && 0 === s[ 5 ] && s[ 6 ] === `seo/testimport-usluga`, JSON.stringify( s ) );
		await page.goto( `${ URL }/?page_id=${ svc }&preview=true`, { waitUntil: 'networkidle' } );
		const hero = await page.evaluate( () => document.querySelector( '.b-hero-service h1' ) && document.querySelector( '.b-hero-service h1' ).textContent.trim() );
		check( 'Услуга: предпросмотр — первый экран с H1 из файла', hero === `${ MARK } услуга`, String( hero ) );

		// ===== Ответ на вопрос: вопрос, кто спросил, кто отвечает, тема, черновик =====
		const ansDir = path.join( tmp, 'answer' );
		const ansFiles = JSON.parse( fx( 'files', path.join( THEME, 'import', 'shablon-otvet.md' ), ansDir ) ).map( ( n ) => path.join( ansDir, n ) );
		const ansMd = path.join( tmp, 'otvet.md' );
		fs.writeFileSync( ansMd, fs.readFileSync( path.join( THEME, 'import', 'shablon-otvet.md' ), 'utf8' ).replace( '# Название материала (H1)', `# ${ MARK } ответ` ) );
		const expert = php( "echo get_posts( array( 'post_type' => 'team', 'numberposts' => 1, 'fields' => 'ids' ) )[0];" );
		const ans = Number( wp( 'trust', 'import', 'run', ansMd, ...ansFiles, `--expert=${ expert }`, '--topic=Robots.txt', `--tags=robots.txt,${ MARK } тег ответа`, '--status=draft', '--porcelain' ) );
		created.push( ans );
		const q = JSON.parse( php( `$p = get_post( ${ ans } ); echo wp_json_encode( array( $p->post_status, $p->post_type, get_post_meta( ${ ans }, 'trust_question', true ), get_post_meta( ${ ans }, 'trust_asker', true ), get_post_meta( ${ ans }, 'trust_asked_at', true ), (int) get_post_meta( ${ ans }, 'trust_expert', true ), wp_get_object_terms( ${ ans }, 'question_topic', array( 'fields' => 'names' ) ), wp_get_post_tags( ${ ans }, array( 'fields' => 'names' ) ) ) );` ) );
		check( 'Ответ: черновик, текст вопроса (абзацы), кто спросил, дата вопроса, кто отвечает, тема, теги',
			'draft' === q[ 0 ] && 'question' === q[ 1 ] && q[ 2 ].includes( '\n\nС чего начать поиск причины?' ) && 'Анна' === q[ 3 ] && '20261103' === q[ 4 ] && Number( expert ) === q[ 5 ] && q[ 6 ].includes( 'Robots.txt' ) && q[ 7 ].includes( `${ MARK } тег ответа` ),
			JSON.stringify( q ) );

		check( 'Консоль без ошибок', 0 === errors.length, errors.slice( 0, 3 ).join( ' | ' ) );
	} catch ( e ) {
		check( `Тест завершился без исключений: ${ e.message.split( '\n' )[ 0 ] }`, false );
	} finally {
		for ( const id of created.filter( Boolean ) ) {
			php( `foreach ( get_posts( array( 'post_type' => 'attachment', 'post_parent' => ${ id }, 'post_status' => 'any', 'numberposts' => -1, 'fields' => 'ids' ) ) as $a ) { wp_delete_attachment( $a, true ); } wp_delete_post( ${ id }, true );` );
		}
		php( `foreach ( get_terms( array( 'taxonomy' => 'post_tag', 'hide_empty' => false, 'search' => '${ MARK }' ) ) as $t ) { wp_delete_term( $t->term_id, 'post_tag' ); }` );
		const end = counts();
		check( 'Уборка: записей и файлов столько же, сколько до теста', JSON.stringify( end ) === JSON.stringify( before ), JSON.stringify( [ before, end ] ) );
		fs.rmSync( tmp, { recursive: true, force: true } );
		await browser.close();
	}
	checkLog();
	finish();
} )();
