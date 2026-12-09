/**
 * Блок «Файл для скачивания» (trust/file, Trust\Files): строка текста — значок с расширением в
 * цвете типа файла, двоеточие, ссылка; файл скачивается (атрибут download), скачивания считаются
 * (колонка «Скачиваний» в медиатеке); картинка через поле блока не переводится в WebP; RAR и 7z
 * загружаются.
 *
 * Запуск: node wp-theme/tests/files.js (стенд запущен, демо-контент импортирован).
 *
 * Демо: статья «Robots.txt: как проверить файл…» — пример файла robots.txt после абзаца
 * «Открытыми оставляют…». Тест создаёт свои файлы, страницу и черновик (помечены ТестФайл) и
 * удаляет их в конце; счётчик демо-файла возвращает прежним.
 */

const fs = require( 'fs' );
const os = require( 'os' );
const path = require( 'path' );
const { launch, URL, THEME, check, finish, clearLog, checkLog, collectConsoleErrors, login, wp } = require( './lib' );

const MARK = 'ТестФайл';
const ARTICLE = `${ URL }/blog/robots-txt-proverka/`;
// Обычный браузер: у Playwright в User-Agent «HeadlessChrome» — такие скачивания не считаются (как боты).
const BROWSER_UA = 'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/124.0 Safari/537.36';
const COLORS = { pdf: '#D92D20', doc: '#2563EB', xls: '#15803D', ppt: '#C2410C', zip: '#A16207', img: '#0E7490', media: '#BE185D', other: '#5A5566' };
const created = { posts: [], media: [] };

const php = ( code ) => wp( 'eval', code );
const rgb = ( hex ) => `rgb(${ [ 1, 3, 5 ].map( ( i ) => parseInt( hex.slice( i, i + 2 ), 16 ) ).join( ', ' ) })`;

/** PHP: блок «Файл для скачивания» с полями (PHP-массив). */
const fileBlock = ( fields ) => `Trust\\Blocks::serialize( 'file', ${ fields } )`;

/** Файл в медиатеке без проверки содержимого (тип — по расширению). */
function upload( name, mime, title, bytes = "'%PDF-1.4 test'" ) {
	const id = php( `$f = wp_upload_bits( '${ name }', null, ${ bytes } ); echo wp_insert_attachment( array( 'post_title' => '${ title }', 'post_mime_type' => '${ mime }', 'post_status' => 'inherit' ), $f['file'] );` );
	created.media.push( id );
	return id;
}

/** Запись с содержимым из PHP-выражения. */
function createPost( type, title, content, status = 'publish' ) {
	const markup = php( `echo ${ content };` );
	const id = wp( 'post', 'create', `--post_type=${ type }`, `--post_title=${ MARK } ${ title }`, `--post_status=${ status }`, `--post_content=${ markup }`, '--porcelain' );
	created.posts.push( id );
	return id;
}

/** Число скачиваний файла. */
const downloads = ( id ) => Number( php( `echo (int) get_post_meta( ${ id }, 'trust_downloads', true );` ) );

/** Сбрасывает «уже скачивал сегодня» для адресов стенда. */
const resetSeen = ( id ) => php( `foreach ( array( '127.0.0.1', '::1' ) as $ip ) { delete_transient( 'trust_download_' . md5( $ip . '|${ id }' ) ); }` );

/** Ждёт, пока условие станет верным (до 5 с). */
async function until( fn ) {
	for ( let i = 0; i < 25; i++ ) {
		if ( await fn() ) {
			return true;
		}
		await new Promise( ( r ) => setTimeout( r, 200 ) );
	}
	return false;
}

/** Данные блоков файла на странице. */
const fileBlocks = ( page ) => page.$$eval( '.b-file', ( list ) => list.map( ( b ) => {
	const a = b.querySelector( 'a' );
	const icon = b.querySelector( '.b-file__icon' );
	const text = b.querySelector( '.b-file__text' );
	// Строки видимого текста ссылки (без скрытого текста для скринридера).
	const range = document.createRange();
	range.selectNodeContents( a ? a.childNodes[ 0 ] : text );
	const lines = [ ...range.getClientRects() ].map( ( r ) => Math.round( r.top ) ).filter( ( v, i, all ) => all.indexOf( v ) === i );
	const first = range.getClientRects()[ 0 ];
	const ib = icon.getBoundingClientRect();
	return {
		cls: b.className,
		tag: b.tagName,
		label: icon.querySelector( 'text' ).textContent,
		color: getComputedStyle( icon ).color,
		fill: getComputedStyle( icon.querySelector( 'text' ) ).fill,
		hidden: icon.getAttribute( 'aria-hidden' ),
		colon: text.firstElementChild && ':' === text.firstElementChild.textContent && 'true' === text.firstElementChild.getAttribute( 'aria-hidden' ),
		link: a ? a.childNodes[ 0 ].textContent : '',
		sr: a && a.querySelector( '.screen-reader-text' ) ? a.querySelector( '.screen-reader-text' ).textContent : '',
		href: a ? a.getAttribute( 'href' ) : '',
		download: a ? a.getAttribute( 'download' ) : null,
		counter: a ? a.dataset.trustDownload || '' : '',
		deco: a ? getComputedStyle( a ).textDecorationLine : '',
		linkColor: a ? getComputedStyle( a ).color : '',
		size: getComputedStyle( b ).fontSize,
		margin: getComputedStyle( b ).marginBottom,
		lines: lines.length,
		// Центр значка — у центра первой строки текста.
		shift: first ? Math.abs( ( ib.top + ib.height / 2 ) - ( first.top + first.height / 2 ) ) : 99,
		prose: !! b.closest( '.prose' ),
		prev: b.previousElementSibling ? b.previousElementSibling.textContent.trim().slice( 0, 40 ) : '',
		section: b.closest( 'section' ) ? b.closest( 'section' ).className : '',
	};
} ) );

( async () => {
	clearLog();
	const tmp = fs.mkdtempSync( path.join( os.tmpdir(), 'trust-files-' ) );
	const browser = await launch();
	const context = await browser.newContext( { viewport: { width: 1280, height: 900 }, userAgent: BROWSER_UA, acceptDownloads: true } );
	const page = await context.newPage();
	const errors = collectConsoleErrors( page );
	const axe = fs.readFileSync( require.resolve( 'axe-core/axe.min.js' ), 'utf8' );
	const runAxe = async ( selector ) => {
		await page.addScriptTag( { content: axe } );
		return page.evaluate( async ( sel ) => ( await window.axe.run( sel, { runOnly: [ 'wcag2a', 'wcag2aa' ] } ) ).violations.map( ( v ) => `${ v.id }: ${ v.nodes.length }` ), selector );
	};
	const demo = Number( php( "echo (int) ( get_posts( array( 'post_type' => 'attachment', 'post_status' => 'any', 'numberposts' => 1, 'fields' => 'ids', 'meta_key' => '_trust_demo_id', 'meta_value' => 'attachment:robots.txt' ) )[0] ?? 0 );" ) );
	const demoCount = demo ? downloads( demo ) : 0;

	try {
		// ===== Регистрация =====
		const reg = JSON.parse( php( "$t = WP_Block_Type_Registry::get_instance()->get_registered( 'trust/file' ); echo wp_json_encode( array( $t ? $t->title : '', in_array( 'file', Trust\\Blocks::GROUPS['trust-common'][1], true ), in_array( 'trust/file', Trust\\Blocks::TEXT_BLOCKS, true ), in_array( 'trust/file', Trust\\Allowed_Blocks::for_post_type( 'page' ), true ), in_array( 'trust/file', Trust\\Allowed_Blocks::for_post_type( 'post' ), true ) ) );" ) );
		check( 'Блок «Файл для скачивания»: в «Общих блоках», внутри «Блока с текстом», на страницах и в записях', JSON.stringify( reg ) === JSON.stringify( [ 'Файл для скачивания', true, true, true, true ] ), JSON.stringify( reg ) );

		// ===== Демо: статья про robots.txt =====
		check( 'Демо: пример robots.txt в медиатеке — файл темы demo/images/robots.txt', demo > 0 && php( `echo md5_file( get_attached_file( ${ demo } ) );` ) === php( "echo md5_file( TRUST_DIR . '/demo/images/robots.txt' );" ), String( demo ) );
		await page.goto( ARTICLE, { waitUntil: 'networkidle' } );
		const [ art ] = await fileBlocks( page );
		check( 'Статья: строка после абзаца «Открытыми оставляют…» — абзац <p> в колонке текста',
			art && 'P' === art.tag && art.prose && art.prev.startsWith( 'Открытыми оставляют' ), JSON.stringify( art ) );
		check( 'Статья: значок «TXT» (серый — прочие типы), двоеточие, ссылка «Пример файла robots.txt для сайта на WordPress»',
			'TXT' === art.label && /\bb-file--other\b/.test( art.cls ) && rgb( COLORS.other ) === art.color && 'true' === art.hidden && art.colon && 'Пример файла robots.txt для сайта на WordPress' === art.link, JSON.stringify( art ) );
		check( 'Статья: ссылка — на сам файл robots.txt с атрибутом download, скринридеру — тип и размер',
			/\/robots\.txt$/.test( art.href ) && 'robots.txt' === art.download && /^ \(файл TXT, \d+ (B|Б)\)$/.test( art.sr ) && /\/trust\/v1\/files\/\d+\/download$/.test( art.counter ), JSON.stringify( [ art.href, art.download, art.sr, art.counter ] ) );
		const para = await page.evaluate( () => {
			const p = [ ...document.querySelectorAll( '.prose > p' ) ].find( ( el ) => el.textContent.startsWith( 'Открытыми оставляют' ) );
			const link = document.querySelector( '.prose a:not([class])' );
			return { size: getComputedStyle( p ).fontSize, margin: getComputedStyle( p ).marginBottom, link: link ? getComputedStyle( link ).color : 'rgb(109, 40, 217)' };
		} );
		check( 'Статья: без своих отступов и фона — шрифт и отступ как у абзаца, ссылка подчёркнута и цвета ссылок текста',
			art.size === para.size && art.margin === para.margin && 'underline' === art.deco && art.linkColor === para.link, JSON.stringify( [ art.size, para.size, art.margin, para.margin, art.deco, art.linkColor ] ) );
		check( 'Статья, 1280 px: значок — по центру строки текста', 1 === art.lines && art.shift <= 2, JSON.stringify( [ art.lines, art.shift ] ) );
		check( 'Статья: axe без нарушений', 0 === ( await runAxe( '.b-file' ) ).length, ( await runAxe( '.b-file' ) ).join( ', ' ) );

		await page.setViewportSize( { width: 390, height: 844 } );
		await page.goto( ARTICLE, { waitUntil: 'networkidle' } );
		const [ phone ] = await fileBlocks( page );
		check( 'Статья, 390 px: текст переносится на вторую строку, значок остаётся у первой', phone.lines >= 2 && phone.shift <= 2, JSON.stringify( [ phone.lines, phone.shift ] ) );
		await page.setViewportSize( { width: 1280, height: 900 } );

		// ===== Скачивание и счётчик =====
		resetSeen( demo );
		await page.goto( ARTICLE, { waitUntil: 'networkidle' } );
		const [ download ] = await Promise.all( [ page.waitForEvent( 'download' ), page.locator( '.b-file a' ).first().click() ] );
		const saved = path.join( tmp, download.suggestedFilename() );
		await download.saveAs( saved );
		check( 'Нажатие на ссылку: файл скачивается (robots.txt, как в теме), страница не уходит',
			'robots.txt' === download.suggestedFilename() && fs.readFileSync( saved, 'utf8' ) === fs.readFileSync( path.join( THEME, 'demo', 'images', 'robots.txt' ), 'utf8' ) && page.url() === ARTICLE,
			`${ download.suggestedFilename() } ${ page.url() }` );
		check( 'Счётчик: скачивание посчитано (+1)', await until( () => downloads( demo ) === demoCount + 1 ), `${ demoCount } → ${ downloads( demo ) }` );
		await Promise.all( [ page.waitForEvent( 'download' ), page.locator( '.b-file a' ).first().click() ] );
		await page.waitForTimeout( 1000 );
		check( 'Счётчик: повтор с того же адреса в течение суток не считается', downloads( demo ) === demoCount + 1, String( downloads( demo ) ) );
		resetSeen( demo );
		const bot = await fetch( `${ URL }/wp-json/trust/v1/files/${ demo }/download`, { method: 'POST', headers: { 'User-Agent': 'Mozilla/5.0 (compatible; YandexBot/3.0)' } } );
		const botJson = await bot.json();
		const notFile = await fetch( `${ URL }/wp-json/trust/v1/files/${ php( "echo get_page_by_path( 'robots-txt-proverka', OBJECT, 'post' )->ID;" ) }/download`, { method: 'POST', headers: { 'User-Agent': BROWSER_UA } } );
		await notFile.arrayBuffer();
		check( 'Счётчик: боты не считаются, запись не из медиатеки — 404', false === botJson.counted && downloads( demo ) === demoCount + 1 && 404 === notFile.status, JSON.stringify( [ botJson, notFile.status ] ) );

		// ===== Медиатека =====
		await login( page );
		await page.goto( `${ URL }/wp-admin/upload.php?mode=list&orderby=trust_files&order=desc`, { waitUntil: 'domcontentloaded' } );
		const list = await page.evaluate( ( id ) => ( {
			head: document.querySelector( 'th#trust_files' ) ? document.querySelector( 'th#trust_files' ).textContent.trim() : '',
			sortable: !! document.querySelector( 'th#trust_files.sortable, th#trust_files.sorted' ),
			first: document.querySelector( '#the-list tr td.trust_files' ) ? document.querySelector( '#the-list tr td.trust_files' ).textContent.trim() : '',
			demo: document.querySelector( `#post-${ id } td.trust_files` ) ? document.querySelector( `#post-${ id } td.trust_files` ).textContent.trim() : '',
		} ), demo );
		check( 'Медиатека списком: колонка «Скачиваний» сортируется, у robots.txt — число скачиваний, при сортировке по убыванию сверху — самый скачиваемый',
			list.head.startsWith( 'Скачиваний' ) && list.sortable && Number( list.demo ) === demoCount + 1 && Number( list.first ) >= demoCount + 1, JSON.stringify( list ) );
		await page.goto( `${ URL }/wp-admin/post.php?post=${ demo }&action=edit`, { waitUntil: 'domcontentloaded' } );
		const field = await page.evaluate( () => {
			const row = document.querySelector( 'tr.compat-field-trust_files' );
			return row ? row.textContent.replace( /\s+/g, ' ' ).trim() : '';
		} );
		check( 'Окно файла: строка «Скачиваний» с числом', field.startsWith( 'Скачиваний' ) && field.includes( String( demoCount + 1 ) ), field );

		// ===== Типы файлов, текст по умолчанию, место на странице =====
		const files = {
			pdf: upload( 'trust-test-predlozhenie.pdf', 'application/pdf', 'Коммерческое предложение' ),
			docx: upload( 'trust-test-dogovor.docx', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'Договор' ),
			xlsx: upload( 'trust-test-yadro.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'Семантическое ядро' ),
			pptx: upload( 'trust-test-prezentaciya.pptx', 'application/vnd.openxmlformats-officedocument.presentationml.presentation', 'Презентация' ),
			zip: upload( 'trust-test-logotipy.zip', 'application/zip', 'Логотипы' ),
			mp3: upload( 'trust-test-podkast.mp3', 'audio/mpeg', 'Подкаст' ),
		};
		// RAR и 7z — настоящей загрузкой (WordPress сверяет содержимое).
		fs.writeFileSync( path.join( tmp, 'trust-test-arhiv.rar' ), Buffer.from( '526172211a0701003392b5e50a01050600050101808000', 'hex' ) );
		fs.writeFileSync( path.join( tmp, 'trust-test-kopiya.7z' ), Buffer.concat( [ Buffer.from( '377abcaf271c0004', 'hex' ), Buffer.alloc( 24 ) ] ) );
		for ( const [ key, name ] of [ [ 'rar', 'trust-test-arhiv.rar' ], [ '7z', 'trust-test-kopiya.7z' ] ] ) {
			let id = '';
			try {
				id = wp( 'media', 'import', path.join( tmp, name ), '--porcelain' );
			} catch ( e ) {
				id = '';
			}
			files[ key ] = id;
			if ( id ) {
				created.media.push( id );
			}
		}
		check( 'Загрузка RAR и 7z разрешена (архивы проходят проверку WordPress)', Number( files.rar ) > 0 && Number( files[ '7z' ] ) > 0, JSON.stringify( [ files.rar, files[ '7z' ] ] ) );
		// Картинка из медиатеки (переведена в WebP, оригинал хранится) — скачивается оригиналом.
		fs.copyFileSync( path.join( THEME, 'demo', 'images', 'project-repair.jpg' ), path.join( tmp, 'trust-test-shema.jpg' ) );
		files.jpg = wp( 'media', 'import', path.join( tmp, 'trust-test-shema.jpg' ), '--title=Схема проезда', '--porcelain' );
		created.media.push( files.jpg );
		const empty = upload( 'trust-test-bez-nazvaniya.pdf', 'application/pdf', 'Прайс-лист на услуги' );

		const order = [ 'pdf', 'docx', 'xlsx', 'pptx', 'zip', 'rar', '7z', 'mp3', 'jpg' ];
		const typesPage = createPost( 'page', 'типы файлов', [
			"serialize_block( array( 'blockName' => 'core/paragraph', 'attrs' => array(), 'innerBlocks' => array(), 'innerHTML' => '<p>Абзац перед файлами.</p>', 'innerContent' => array( '<p>Абзац перед файлами.</p>' ) ) )",
			...order.map( ( k ) => fileBlock( `array( 'file' => ${ files[ k ] }, 'text' => 'Файл ${ k }' )` ) ),
			fileBlock( `array( 'file' => ${ empty } )` ),
			"Trust\\Blocks::serialize( 'notice', require TRUST_DIR . '/blocks/notice/example.php' )",
			fileBlock( `array( 'file' => ${ files.zip }, 'text' => 'Отдельно после блока' )` ),
			`Trust\\Blocks::serialize( 'text', array(), '<!-- wp:paragraph --><p>Текст блока.</p><!-- /wp:paragraph -->' . "\\n\\n" . ${ fileBlock( `array( 'file' => ${ files.pdf }, 'text' => 'Внутри блока с текстом' )` ) } )`,
			fileBlock( "array( 'file' => 0, 'text' => 'Без файла' )" ),
		].join( ' . "\\n\\n" . ' ) );
		await page.goto( `${ URL }/?page_id=${ typesPage }`, { waitUntil: 'networkidle' } );
		const types = await fileBlocks( page );
		const want = { pdf: [ 'PDF', 'pdf' ], docx: [ 'DOCX', 'doc' ], xlsx: [ 'XLSX', 'xls' ], pptx: [ 'PPTX', 'ppt' ], zip: [ 'ZIP', 'zip' ], rar: [ 'RAR', 'zip' ], '7z': [ '7Z', 'zip' ], mp3: [ 'MP3', 'media' ], jpg: [ 'JPG', 'img' ] };
		const wrong = order.filter( ( k, i ) => ! types[ i ] || types[ i ].label !== want[ k ][ 0 ] || ! types[ i ].cls.includes( `b-file--${ want[ k ][ 1 ] }` ) || types[ i ].color !== rgb( COLORS[ want[ k ][ 1 ] ] ) || `Файл ${ k }` !== types[ i ].link );
		check( 'Типы: PDF красный, DOCX синий, XLSX зелёный, PPTX оранжевый, ZIP, RAR, 7Z коричневые, MP3 малиновый, JPG бирюзовый', 0 === wrong.length, JSON.stringify( wrong.map( ( k ) => [ k, types[ order.indexOf( k ) ] && types[ order.indexOf( k ) ].label, types[ order.indexOf( k ) ] && types[ order.indexOf( k ) ].color ] ) ) );
		const contrast = await page.$$eval( '.b-file__icon', ( icons ) => icons.map( ( icon ) => {
			const lum = ( c ) => {
				const [ r, g, b ] = c.match( /\d+/g ).slice( 0, 3 ).map( ( v ) => {
					const s = v / 255;
					return s <= 0.03928 ? s / 12.92 : ( ( s + 0.055 ) / 1.055 ) ** 2.4;
				} );
				return 0.2126 * r + 0.7152 * g + 0.0722 * b;
			};
			return 1.05 / ( lum( getComputedStyle( icon ).color ) + 0.05 );
		} ) );
		check( 'Белые буквы на плашке значка — контраст не меньше 4,5 : 1 у всех цветов', contrast.every( ( c ) => c >= 4.5 ), contrast.map( ( c ) => c.toFixed( 2 ) ).join( ', ' ) );
		const jpg = types[ order.indexOf( 'jpg' ) ];
		check( 'Картинка, переведённая в WebP, скачивается оригиналом JPG (пока он хранится)', /trust-test-shema\.jpg$/.test( jpg.href ) && 'trust-test-shema.jpg' === jpg.download, JSON.stringify( [ jpg.href, jpg.download ] ) );
		const noText = types[ order.length ];
		check( 'Текст ссылки не заполнен — название файла в медиатеке', noText && 'Прайс-лист на услуги' === noText.link, JSON.stringify( noText ) );
		const emptySections = await page.$$eval( 'section.b-text', ( list ) => list.filter( ( s ) => '' === s.textContent.trim() ).length );
		check( 'Без файла блока на сайте нет (ни пустого абзаца, ни пустой колонки текста)', ! types.some( ( t ) => 'Без файла' === t.link ) && 12 === types.length && 0 === emptySections, `${ types.length } ${ emptySections }` );
		const place = await page.evaluate( () => {
			const blocks = [ ...document.querySelectorAll( '.b-file' ) ];
			const firstProse = blocks[ 0 ].closest( '.prose' );
			return {
				together: blocks.slice( 0, 10 ).every( ( b ) => b.closest( '.prose' ) === firstProse ) && firstProse.querySelector( 'p' ).textContent === 'Абзац перед файлами.',
				alone: blocks[ 10 ].closest( 'section.b-text .prose' ) !== null && blocks[ 10 ].closest( '.prose' ) !== firstProse && blocks[ 10 ].closest( '.prose' ).children.length === 1,
				inText: blocks[ 11 ].closest( '.prose' ) !== null && blocks[ 11 ].closest( '.prose' ).textContent.includes( 'Текст блока.' ),
				section: firstProse.closest( 'section' ) ? firstProse.closest( 'section' ).className : '',
			};
		} );
		check( 'Страница: файлы — в колонке текста вместе с соседним абзацем; после блока темы — своей колонкой текста; внутри «Блока с текстом» — в его тексте',
			place.together && place.alone && place.inText && /\bb-text\b/.test( place.section ), JSON.stringify( place ) );
		check( 'Страница с файлами: axe без нарушений', 0 === ( await runAxe( '.page-entry__content' ) ).length, ( await runAxe( '.page-entry__content' ) ).join( ', ' ) );

		php( `Trust\\Images::drop_original( ${ files.jpg } );` );
		await page.goto( `${ URL }/?page_id=${ typesPage }`, { waitUntil: 'networkidle' } );
		const webp = ( await fileBlocks( page ) )[ order.indexOf( 'jpg' ) ];
		check( 'Оригинал картинки удалён — скачивается WebP (значок WEBP)', /trust-test-shema\.webp$/.test( webp.href ) && 'WEBP' === webp.label, JSON.stringify( [ webp.href, webp.label ] ) );

		// ===== Ширины =====
		const wide = [];
		for ( const url of [ ARTICLE, `${ URL }/?page_id=${ typesPage }` ] ) {
			for ( const w of [ 1440, 1280, 1024, 768, 600, 390, 320, 280 ] ) {
				await page.setViewportSize( { width: w, height: 900 } );
				await page.goto( url, { waitUntil: 'networkidle' } );
				const bad = await page.evaluate( () => document.documentElement.scrollWidth > window.innerWidth || [ ...document.querySelectorAll( '.b-file' ) ].some( ( b ) => b.getBoundingClientRect().right > window.innerWidth ) );
				if ( bad ) {
					wide.push( `${ url.includes( 'page_id' ) ? 'страница' : 'статья' } ${ w }` );
				}
			}
		}
		check( 'Статья и страница с файлами: 1440–280 px без прокрутки вбок', 0 === wide.length, wide.join( ', ' ) );
		await page.setViewportSize( { width: 1400, height: 900 } );

		// ===== Редактор: картинка через поле блока остаётся в своём формате =====
		const draft = createPost( 'post', 'загрузка в поле', fileBlock( "array( 'text' => 'Схема в PNG' )" ), 'draft' );
		await page.goto( `${ URL }/wp-admin/post.php?post=${ draft }&action=edit`, { waitUntil: 'domcontentloaded' } );
		const canvas = page.frameLocator( 'iframe[name="editor-canvas"]' );
		await canvas.locator( '.b-file' ).first().waitFor( { timeout: 60000 } );
		const warn = await canvas.locator( '.trust-block-warning' ).first().textContent().catch( () => '' );
		const placeholder = await canvas.locator( '.b-file' ).first().innerText();
		check( 'Редактор: без файла — подсказка «Выберите файл в настройках блока.» и заглушка «ФАЙЛ»', 'Выберите файл в настройках блока.' === warn && /ФАЙЛ\s*:\s*Схема в PNG/.test( placeholder ), JSON.stringify( [ warn, placeholder ] ) );
		await canvas.locator( '.b-file' ).first().click();
		await page.locator( '.acf-field-file a[data-name="add"]' ).first().click();
		await page.locator( '.media-modal' ).waitFor();
		await page.locator( '.media-modal #menu-item-upload' ).click().catch( () => {} );
		fs.copyFileSync( path.join( THEME, 'screenshot.png' ), path.join( tmp, 'trust-test-skhema.png' ) );
		await page.locator( '.media-modal input[type=file]' ).first().setInputFiles( path.join( tmp, 'trust-test-skhema.png' ) );
		const uploaded = await until( () => '' !== php( "echo (int) ( get_posts( array( 'post_type' => 'attachment', 'post_status' => 'any', 'numberposts' => 1, 'fields' => 'ids', 's' => 'trust-test-skhema' ) )[0] ?? 0 ) ?: '';" ) );
		await page.waitForTimeout( 1500 );
		await page.locator( '.media-modal .media-button-select' ).click();
		const pngId = php( "echo (int) ( get_posts( array( 'post_type' => 'attachment', 'post_status' => 'any', 'numberposts' => 1, 'fields' => 'ids', 's' => 'trust-test-skhema' ) )[0] ?? 0 );" );
		created.media.push( pngId );
		const png = JSON.parse( php( `$m = wp_get_attachment_metadata( ${ pngId } ); echo wp_json_encode( array( get_post_mime_type( ${ pngId } ), wp_basename( get_attached_file( ${ pngId } ) ), array_values( array_unique( array_map( static fn( $s ) => pathinfo( $s['file'], PATHINFO_EXTENSION ), $m['sizes'] ?? array() ) ) ), $m['original_image'] ?? '', get_post_meta( ${ pngId }, '_trust_keep_format', true ), in_array( ${ pngId }, Trust\\Images::pending_ids(), true ), is_wp_error( Trust\\Images::convert_attachment( ${ pngId } ) ) ) );` ) );
		check( 'Редактор: PNG, загруженный через поле «Файл», остался PNG (и размеры PNG, без WebP), перевод в WebP его не трогает',
			uploaded && 'image/png' === png[ 0 ] && 'trust-test-skhema.png' === png[ 1 ] && JSON.stringify( png[ 2 ] ) === '["png"]' && '' === png[ 3 ] && '1' === png[ 4 ] && false === png[ 5 ] && true === png[ 6 ], JSON.stringify( png ) );
		await canvas.locator( '.b-file text' ).first().filter( { hasText: 'PNG' } ).waitFor( { timeout: 15000 } ).catch( () => {} );
		const preview = await canvas.locator( '.b-file' ).first().evaluate( ( b ) => [ b.querySelector( 'text' ).textContent, b.querySelector( 'a' ) ? b.querySelector( 'a' ).getAttribute( 'tabindex' ) : null ] );
		check( 'Редактор: превью — значок PNG, ссылка не в порядке Tab', 'PNG' === preview[ 0 ] && '-1' === preview[ 1 ], JSON.stringify( preview ) );

		check( 'Консоль без ошибок', 0 === errors.length, errors.slice( 0, 3 ).join( ' | ' ) );
	} catch ( e ) {
		check( `Тест завершился без исключений: ${ e.message.split( '\n' )[ 0 ] }`, false );
	} finally {
		for ( const id of created.posts ) {
			wp( 'post', 'delete', String( id ), '--force' );
		}
		for ( const id of created.media ) {
			try {
				wp( 'post', 'delete', String( id ), '--force' );
			} catch ( e ) {}
		}
		if ( demo ) {
			wp( 'post', 'meta', 'update', String( demo ), 'trust_downloads', String( demoCount ) );
			resetSeen( demo );
		}
		fs.rmSync( tmp, { recursive: true, force: true } );
		await browser.close();
	}
	checkLog();
	finish();
} )();
