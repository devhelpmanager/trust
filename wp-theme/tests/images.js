/**
 * Картинки в WebP (Trust\Images): каждая JPG и PNG, загруженная на сайт, сразу пересохраняется в
 * WebP (не больше 2560 px, поворот по EXIF), размеры — тоже WebP, на страницах — обработанные
 * файлы; оригиналы хранятся и удаляются кнопкой; картинки, загруженные раньше, переводятся кнопкой
 * или командой с заменой адресов в тексте записей.
 *
 * Запуск: node wp-theme/tests/images.js (стенд запущен, демо-контент импортирован).
 *
 * Загрузка — как в медиатеке (Медиафайлы → Добавить), как в редакторе блоков (REST API) и как
 * `wp media import`; картинки «как до перевода» создаёт fixtures/trust-test-images.php. Тест
 * создаёт свои картинки и записи и удаляет их в конце; кнопка «Удалить оригиналы» удаляет и
 * оригиналы демо-картинок (на сайте они не выводятся).
 */

const fs = require( 'fs' );
const os = require( 'os' );
const path = require( 'path' );
const { URL: Address } = require( 'url' );
const { launch, URL, THEME, check, finish, wp, clearLog, checkLog, login, collectConsoleErrors } = require( './lib' );

const FIXTURE = path.join( __dirname, 'fixtures', 'trust-test-images.php' );
const ADMIN = `${ URL }/wp-admin/upload.php?page=trust-images`;
const fx = ( ...args ) => wp( 'eval-file', FIXTURE, ...args );
const info = ( id ) => JSON.parse( fx( 'info', String( id ) ) );
const created = { media: [], posts: [] };

/** Все размеры — WebP и файлы на месте. */
const sizesOk = ( i ) => Object.keys( i.sizes ).length > 0 && Object.values( i.sizes ).every( ( [ file, exists, mime ] ) => /\.webp$/.test( file ) && exists && 'image/webp' === mime );

/** Цвет примерно такой (WebP с потерями). */
const near = ( px, rgb ) => px && rgb.every( ( v, n ) => Math.abs( px[ n ] - v ) <= 12 );

/** Запись с текстом, помечена как тестовая. */
function createPost( title, content = '', extra = [] ) {
	const id = wp( 'post', 'create', '--post_type=post', `--post_title=${ title }`, '--post_status=publish', `--post_content=${ content }`, '--porcelain', ...extra );
	created.posts.push( id );
	return id;
}

/** Сводка на странице «Картинки WebP»: [в WebP, ещё JPG и PNG, оригиналов]. */
async function adminStats( page ) {
	const text = await page.locator( '.trust-images' ).innerText();
	const num = ( re ) => Number( ( text.match( re ) || [] )[ 1 ] ?? -1 );
	return [ num( /В WebP: (\d+)/ ), num( /Ещё в JPG и PNG: (\d+)/ ), /Оригиналов нет\./.test( text ) ? 0 : num( /Хранится оригиналов: (\d+)/ ) ];
}

/** Нажимает кнопку страницы «Картинки WebP» и ждёт, пока страница перезагрузится. */
async function press( page, name ) {
	await Promise.all( [
		page.waitForNavigation( { timeout: 180000 } ),
		page.getByRole( 'button', { name } ).click(),
	] );
	await page.waitForLoadState( 'networkidle' );
}

/** Картинки страницы: адрес, srcset, загрузилась ли. */
async function pageImages( page, url, selector = 'img' ) {
	await page.goto( url, { waitUntil: 'networkidle' } );
	return page.$$eval( selector, ( imgs ) => imgs.filter( ( i ) => i.src.includes( '/wp-content/uploads/' ) ).map( ( i ) => ( {
		src: i.currentSrc || i.src,
		srcset: ( i.getAttribute( 'srcset' ) || '' ).split( ',' ).map( ( s ) => s.trim().split( ' ' )[ 0 ] ).filter( Boolean ),
		loaded: i.complete && i.naturalWidth > 0,
	} ) ) );
}

( async () => {
	clearLog();
	const tmp = fs.mkdtempSync( path.join( os.tmpdir(), 'trust-webp-' ) );
	let keep = '1';
	try {
		keep = wp( 'option', 'get', 'trust_keep_originals' );
	} catch ( e ) {}
	const browser = await launch();
	const page = await browser.newPage();
	const errors = collectConsoleErrors( page );

	try {
		// ===== Сервер и настройки =====
		const orientation = fx( 'make', tmp );
		check( 'Тестовые картинки созданы (в большом фото — поворот в EXIF)', '6' === orientation, orientation );
		const status = wp( 'trust', 'images', 'status' );
		check( 'wp trust images status: сервер умеет WebP, оригиналы новых картинок хранятся', /Сервер умеет WebP: да/.test( status ) && /Хранить оригиналы новых картинок: да/.test( status ), status.replace( /\n/g, ' | ' ) );

		const routes = await ( await fetch( `${ URL }/wp-json/` ) ).json();
		check( 'Обработка картинок в браузере (WordPress 7.1) выключена — картинки обрабатывает сервер (нет адреса …/sideload)',
			! Object.keys( routes.routes ).some( ( r ) => r.endsWith( '/sideload' ) ) );

		// ===== Загрузка в медиатеке: большое фото с поворотом в EXIF =====
		await login( page );
		await page.goto( `${ URL }/wp-admin/media-new.php` );
		await page.locator( '#plupload-upload-ui input[type=file]' ).setInputFiles( path.join( tmp, 'foto-povorot.jpg' ) );
		const edit = page.locator( '#media-items .media-item a.edit-attachment' ).first();
		await edit.waitFor( { timeout: 120000 } );
		const photo = Number( new Address( await edit.getAttribute( 'href' ), URL ).searchParams.get( 'post' ) );
		created.media.push( photo );
		const p = info( photo );
		check( 'Медиатека: JPG 3000×2000 стал WebP — foto-povorot.webp, image/webp',
			'image/webp' === p.mime && 'foto-povorot.webp' === p.file && p.exists, `${ p.mime } ${ p.file }` );
		check( 'Медиатека: повёрнут по EXIF и уменьшен до 2560 px по длинной стороне — 1707×2560, без «-scaled»',
			1707 === p.width && 2560 === p.height && '' === p.originalImage && ! /-scaled/.test( p.file ), `${ p.width }×${ p.height } ${ p.originalImage }` );
		check( 'Медиатека: картинка повёрнута верно — синий угол снимка справа вверху, красный слева',
			near( p.px.tr, [ 30, 90, 200 ] ) && near( p.px.bl, [ 200, 60, 40 ] ), JSON.stringify( p.px ) );
		check( 'Медиатека: все размеры, которые нарезает WordPress, — WebP', sizesOk( p ), JSON.stringify( p.sizes ) );
		check( 'Медиатека: оригинал foto-povorot.jpg хранится рядом (не выводится на сайте)',
			p.original && 'foto-povorot.jpg' === p.original[ 0 ] && p.original[ 1 ], JSON.stringify( p.original ) );

		// На странице — WebP: обложка записи и картинка в тексте.
		const post = createPost( 'Тест WebP: обложка', `<p><img class="wp-image-${ photo }" src="${ p.urls.medium || p.url }" alt="Тест"></p>`, [ `--meta_input={"_thumbnail_id":"${ photo }"}` ] );
		const shown = await pageImages( page, `${ URL }/?p=${ post }` );
		check( 'На странице записи картинки — WebP (адрес и все варианты srcset), загружаются',
			shown.length >= 1 && shown.every( ( i ) => /\.webp$/.test( i.src ) && i.srcset.every( ( s ) => /\.webp$/.test( s ) ) && i.loaded ), JSON.stringify( shown ) );

		// ===== Загрузка из редактора блоков (REST API): PNG с прозрачностью =====
		await page.goto( `${ URL }/wp-admin/` );
		const nonce = await page.evaluate( async () => ( await fetch( '/wp-admin/admin-ajax.php?action=rest-nonce' ) ).text() );
		const res = await page.request.post( `${ URL }/wp-json/wp/v2/media`, {
			headers: { 'X-WP-Nonce': nonce, 'Content-Type': 'image/png', 'Content-Disposition': 'attachment; filename="prozrachnyj.png"' },
			data: fs.readFileSync( path.join( tmp, 'prozrachnyj.png' ) ),
		} );
		const rest = await res.json();
		created.media.push( rest.id );
		const sizes = Object.values( ( rest.media_details || {} ).sizes || {} );
		check( 'Редактор блоков (REST API): PNG стал WebP, в ответе — адреса WebP всех размеров',
			201 === res.status() && 'image/webp' === rest.mime_type && /prozrachnyj\.webp$/.test( rest.source_url ) && sizes.length > 0 && sizes.every( ( s ) => /\.webp$/.test( s.source_url ) ),
			`${ res.status() } ${ rest.mime_type } ${ rest.source_url }` );
		const a = info( rest.id );
		check( 'Прозрачность PNG сохранена: угол прозрачный, круг непрозрачный',
			a.px && 127 === a.px.tl[ 3 ] && 0 === a.px.c[ 3 ] && near( a.px.c, [ 20, 160, 90 ] ), JSON.stringify( a.px ) );

		// ===== wp media import: PNG с палитрой, GIF =====
		const [ pal, palAlpha, gif ] = [ 'palitra.png', 'palitra-prozrachnaya.png', 'animaciya.gif' ].map( ( f ) => {
			const id = wp( 'media', 'import', path.join( tmp, f ), '--porcelain' );
			created.media.push( id );
			return info( id );
		} );
		check( 'PNG с палитрой (индексированные цвета) — полноценный WebP с размерами, а не пустой файл',
			'image/webp' === pal.mime && pal.bytes > 0 && 640 === pal.width && sizesOk( pal ) && near( pal.px.c, [ 220, 30, 30 ] ) && near( pal.px.tl, [ 255, 255, 255 ] ),
			JSON.stringify( [ pal.mime, pal.bytes, pal.width, pal.px ] ) );
		check( 'PNG с палитрой и прозрачным цветом — прозрачность сохранена', palAlpha.px && 127 === palAlpha.px.tl[ 3 ], JSON.stringify( palAlpha.px ) );
		check( 'GIF не переводится (может быть анимацией): image/gif, размеры GIF, без оригинала',
			'image/gif' === gif.mime && 'animaciya.gif' === gif.file && Object.values( gif.sizes ).every( ( [ f ] ) => /\.gif$/.test( f ) ) && null === gif.original,
			JSON.stringify( [ gif.mime, gif.file, gif.sizes, gif.original ] ) );

		// ===== Вес: обычное фото =====
		const photoFile = path.join( tmp, 'foto-ves.jpg' );
		fs.copyFileSync( path.join( THEME, 'demo', 'images', 'project-repair.jpg' ), photoFile );
		const heavy = wp( 'media', 'import', photoFile, '--porcelain' );
		created.media.push( heavy );
		const h = info( heavy );
		check( 'Вес: WebP заметно легче исходного JPG (не больше 80 %)', 'image/webp' === h.mime && h.bytes <= h.original[ 2 ] * 0.8,
			`${ h.bytes } из ${ h.original && h.original[ 2 ] } байт` );

		// ===== Демо-контент =====
		const demo = Number( fx( 'demo', photoFile ) );
		created.media.push( demo );
		const d = info( demo );
		check( 'Импорт демо-контента: картинки сразу в WebP, оригинал хранится', 'image/webp' === d.mime && 'trust-test-webp.webp' === d.file && sizesOk( d ) && d.original && d.original[ 1 ],
			JSON.stringify( [ d.mime, d.file, d.original ] ) );

		// ===== Сервер не умеет WebP =====
		const unsupported = JSON.parse( fx( 'unsupported', photoFile ) );
		check( 'Сервер не умеет WebP: загрузка остаётся как есть (JPG), обработка в браузере не выключается, размеры — в формате исходника',
			false === unsupported[ 0 ] && 'image/jpeg' === unsupported[ 1 ] && unsupported[ 2 ] && true === unsupported[ 3 ] && ! Object.values( unsupported[ 4 ] ).includes( 'image/webp' ),
			JSON.stringify( unsupported ) );

		// ===== Картинки, загруженные раньше =====
		const oldPhoto = Number( fx( 'legacy', path.join( tmp, 'staroe-foto.jpg' ), 'staroe-foto.jpg' ) );
		const oldPng = Number( fx( 'legacy', path.join( tmp, 'prozrachnyj.png' ), 'staraya-kartinka.png' ) );
		created.media.push( oldPhoto, oldPng );
		const o1 = info( oldPhoto );
		const o2 = info( oldPng );
		check( 'Картинки «как до перевода»: JPG с «-scaled» и размерами JPG, PNG с размерами PNG',
			'image/jpeg' === o1.mime && /staroe-foto-scaled\.jpg$/.test( o1.file ) && 'staroe-foto.jpg' === o1.originalImage && Object.values( o1.sizes ).every( ( [ f ] ) => /\.jpg$/.test( f ) ) &&
			'image/png' === o2.mime && Object.values( o2.sizes ).every( ( [ f ] ) => /\.png$/.test( f ) ), JSON.stringify( [ o1.file, o1.originalImage, o2.file ] ) );
		const site = new Address( URL ).host;
		const oldContent = [
			`<p><img src="${ o1.url }" alt="1"></p>`,
			`<p><img src="${ o1.urls.medium }" alt="2"></p>`,
			`<p><a href="${ o1.url.replace( /-scaled\.jpg$/, '.jpg' ) }">оригинал</a></p>`,
			`<p><img src="${ o2.url.replace( /^https?:\/\/[^/]+/, '' ) }" alt="3"></p>`,
			`<!-- wp:trust-test/data {"url":"${ o2.urls.thumbnail.replace( /\//g, '\\/' ) }"} /-->`,
			`<p><a href="${ o1.urls.thumbnail.replace( 'http://', 'https://' ) }">https</a></p>`,
		].join( '\n' );
		const oldPost = createPost( 'Тест WebP: старые картинки', oldContent );

		await page.goto( ADMIN, { waitUntil: 'networkidle' } );
		const before = await adminStats( page );
		check( 'Страница «Медиафайлы → Картинки WebP»: сводка, картинок в JPG и PNG — не меньше двух', before[ 1 ] >= 2 && before[ 0 ] > 0, JSON.stringify( before ) );
		await press( page, 'Перевести в WebP' );
		const after = await adminStats( page );
		check( 'Кнопка «Перевести в WebP»: все картинки в WebP, в JPG и PNG — 0', 0 === after[ 1 ] && after[ 0 ] === before[ 0 ] + before[ 1 ], JSON.stringify( after ) );
		check( 'Кнопка «Перевести в WebP» неактивна, когда переводить нечего', await page.getByRole( 'button', { name: 'Перевести в WebP' } ).isDisabled() );

		const n1 = info( oldPhoto );
		const n2 = info( oldPng );
		check( 'Перевод: JPG собран заново из полного оригинала — staroe-foto.webp 2560×1707, размеры WebP',
			'image/webp' === n1.mime && 'staroe-foto.webp' === n1.file && 2560 === n1.width && 1707 === n1.height && sizesOk( n1 ), `${ n1.file } ${ n1.width }×${ n1.height }` );
		const leftovers = fs.readdirSync( n1.dir ).filter( ( f ) => /^staroe-foto.*\.jpg$/.test( f ) );
		check( 'Перевод: прежние «-scaled» и размеры JPG удалены, исходник staroe-foto.jpg остался оригиналом',
			JSON.stringify( leftovers ) === '["staroe-foto.jpg"]' && n1.original && 'staroe-foto.jpg' === n1.original[ 0 ], JSON.stringify( [ leftovers, n1.original ] ) );
		check( 'Перевод: PNG → staraya-kartinka.webp, прозрачность сохранена, оригинал PNG хранится',
			'image/webp' === n2.mime && 'staraya-kartinka.webp' === n2.file && 127 === n2.px.tl[ 3 ] && sizesOk( n2 ) && n2.original && 'staraya-kartinka.png' === n2.original[ 0 ], JSON.stringify( [ n2.file, n2.original ] ) );

		const content = wp( 'post', 'get', oldPost, '--field=post_content' );
		const expected = [
			n1.url, n1.urls.medium, n1.url,
			n2.url.replace( /^https?:\/\/[^/]+/, '' ),
			n2.urls.thumbnail.replace( /\//g, '\\/' ),
			n1.urls.thumbnail.replace( 'http://', 'https://' ),
		];
		check( 'Адреса в тексте записи заменены на WebP: основной файл, размер, оригинал, относительный адрес, адрес в JSON блока, https://',
			! /\.(jpg|png)/.test( content ) && expected.every( ( u ) => content.includes( u ) ), content.replace( /\n/g, ' ' ).slice( 0, 400 ) );
		check( 'В тексте записи не задеты чужие адреса (домен сайта на месте)', content.includes( site ) );
		const oldShown = await pageImages( page, `${ URL }/?p=${ oldPost }` );
		check( 'Страница записи: картинки WebP загружаются', oldShown.length >= 3 && oldShown.every( ( i ) => /\.webp$/.test( i.src ) && i.loaded ), JSON.stringify( oldShown ) );

		// Командой: wp trust images convert.
		const oldPal = Number( fx( 'legacy', path.join( tmp, 'palitra.png' ), 'staraya-palitra.png' ) );
		created.media.push( oldPal );
		const cli = wp( 'trust', 'images', 'convert' );
		const n3 = info( oldPal );
		check( 'wp trust images convert: «Переведено в WebP: 1», PNG с палитрой → WebP', /Переведено в WebP: 1\./.test( cli ) && 'image/webp' === n3.mime && n3.bytes > 0 && sizesOk( n3 ), cli.replace( /\n/g, ' | ' ) );
		check( 'wp trust images convert повторно: «Все картинки уже в WebP»', /Все картинки уже в WebP/.test( wp( 'trust', 'images', 'convert' ) ) );

		// Страницы демо-контента — только WebP.
		const demoPages = [ '/', '/blog/', '/portfolio/' ];
		const notWebp = [];
		let checkedImages = 0;
		for ( const u of demoPages ) {
			const images = await pageImages( page, URL + u );
			checkedImages += images.length;
			images.forEach( ( i ) => [ i.src, ...i.srcset ].forEach( ( s ) => /\.webp$/.test( s ) || notWebp.push( s ) ) );
		}
		check( 'Страницы демо-контента (главная, блог, портфолио): все картинки из медиатеки — WebP', notWebp.length === 0 && checkedImages > 10, `${ checkedImages } картинок; ${ JSON.stringify( notWebp.slice( 0, 3 ) ) }` );

		// ===== Оригиналы =====
		const photoOriginal = path.join( p.dir, p.original[ 0 ] );
		wp( 'post', 'delete', String( photo ), '--force' );
		created.media.splice( created.media.indexOf( photo ), 1 );
		check( 'Картинку удалили из медиатеки — удалён и её оригинал', ! fs.existsSync( photoOriginal ) && ! fs.existsSync( path.join( p.dir, p.file ) ), photoOriginal );

		// «Хранить оригиналы новых картинок» — выключить.
		await page.goto( ADMIN, { waitUntil: 'networkidle' } );
		await page.getByLabel( 'Хранить оригиналы новых картинок' ).uncheck();
		await Promise.all( [ page.waitForNavigation(), page.getByRole( 'button', { name: 'Сохранить' } ).click() ] );
		const off = wp( 'option', 'get', 'trust_keep_originals' );
		check( 'Настройка «Хранить оригиналы новых картинок» выключается', '0' === off && ! await page.getByLabel( 'Хранить оригиналы новых картинок' ).isChecked(), off );
		const noOrig = wp( 'media', 'import', path.join( tmp, 'palitra-prozrachnaya.png' ), '--title=Без оригинала', '--porcelain' );
		created.media.push( noOrig );
		const n4 = info( noOrig );
		const pngLeft = fs.readdirSync( n4.dir ).filter( ( f ) => f === n4.file.replace( /\.webp$/, '.png' ) );
		check( 'Оригиналы не хранятся: новая картинка — только WebP, PNG удалён', 'image/webp' === n4.mime && null === n4.original && 0 === pngLeft.length, JSON.stringify( [ n4.file, n4.original, pngLeft ] ) );
		check( 'wp trust images keep-originals on — оригиналы снова хранятся',
			/хранятся/.test( wp( 'trust', 'images', 'keep-originals', 'on' ) ) && '1' === wp( 'option', 'get', 'trust_keep_originals' ) );

		// «Удалить оригиналы».
		await page.goto( ADMIN, { waitUntil: 'networkidle' } );
		const withOriginals = await adminStats( page );
		page.once( 'dialog', ( dialog ) => dialog.dismiss() );
		await page.getByRole( 'button', { name: 'Удалить оригиналы' } ).click();
		await page.waitForTimeout( 500 );
		check( 'Удалить оригиналы: «Отмена» в подтверждении — ничего не удаляется', withOriginals[ 2 ] > 0 && JSON.stringify( await adminStats( page ) ) === JSON.stringify( withOriginals ) && fs.existsSync( path.join( n1.dir, 'staroe-foto.jpg' ) ),
			JSON.stringify( withOriginals ) );
		page.once( 'dialog', ( dialog ) => dialog.accept() );
		await press( page, 'Удалить оригиналы' );
		const cleaned = await adminStats( page );
		const kept = [ [ n1.dir, 'staroe-foto.jpg' ], [ n2.dir, 'staraya-kartinka.png' ], [ h.dir, h.original[ 0 ] ] ].filter( ( [ dir, f ] ) => fs.existsSync( path.join( dir, f ) ) );
		check( 'Кнопка «Удалить оригиналы»: «Оригиналов нет», файлы удалены, картинки WebP на месте',
			0 === cleaned[ 2 ] && 0 === kept.length && null === info( oldPhoto ).original && fs.existsSync( path.join( n1.dir, n1.file ) ), JSON.stringify( [ cleaned, kept ] ) );
		check( 'Кнопка «Удалить оригиналы» неактивна, когда удалять нечего', await page.getByRole( 'button', { name: 'Удалить оригиналы' } ).isDisabled() );
		check( 'wp trust images delete-originals --yes: «Оригиналов нет»', /Оригиналов нет/.test( wp( 'trust', 'images', 'delete-originals', '--yes' ) ) );

		// Защита: запрос без правильного кода безопасности отклоняется.
		const forged = await page.request.post( `${ URL }/wp-admin/admin-ajax.php`, { form: { action: 'trust_images', op: 'delete', _wpnonce: 'wrong' } } );
		check( 'Порции работы (admin-ajax) без кода безопасности отклоняются (403)', 403 === forged.status(), String( forged.status() ) );
		check( 'Консоль админки и страниц без ошибок', 0 === errors.length, errors.slice( 0, 3 ).join( ' | ' ) );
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
		wp( 'option', 'update', 'trust_keep_originals', keep );
		fs.rmSync( tmp, { recursive: true, force: true } );
		await browser.close();
	}
	checkLog();
	finish();
} )();
