/**
 * Общие помощники автотестов темы Trust.
 */

const { execFileSync } = require( 'child_process' );
const fs = require( 'fs' );
const os = require( 'os' );
const path = require( 'path' );

const URL = process.env.TRUST_URL || 'http://localhost:8080';
const DEV_DIR = process.env.TRUST_DEV_DIR || path.join( os.homedir(), 'wp-dev' );
const LOG = path.join( DEV_DIR, 'debug.log' );
const LOCAL = path.join( __dirname, '..', 'bin', 'local.sh' );
const OUT = path.join( __dirname, 'output' );

fs.mkdirSync( OUT, { recursive: true } );

/** Результаты проверок текущего теста. */
const results = [];

/**
 * Записывает результат проверки и печатает его.
 *
 * @param {string}  name    Что проверяем.
 * @param {boolean} ok      Пройдено ли.
 * @param {string}  details Подробности (необязательно).
 */
function check( name, ok, details = '' ) {
	results.push( { name, ok: !! ok, details } );
	console.log( `${ ok ? '✓' : '✗' } ${ name }${ details ? ' — ' + details : '' }` );
	// Сверка с макетом: результат последнего comparePng() — в общий журнал для отчёта (report.js).
	if ( lastCompare && /совпадение/.test( name ) ) {
		fs.appendFileSync( COMPARE_LOG, JSON.stringify( { ...lastCompare, check: name, ok: !! ok, test: path.basename( process.argv[ 1 ] || '', '.js' ), at: new Date().toISOString() } ) + '\n' );
		lastCompare = null;
	}
}

// Журнал сверок с макетами: строка JSON на каждое сравнение (снимки — в output/).
const COMPARE_LOG = path.join( __dirname, 'output', 'compare.jsonl' );
let lastCompare = null;

/**
 * Печатает итог и завершает процесс с кодом 1, если есть проваленные проверки.
 */
function finish() {
	const failed = results.filter( ( r ) => ! r.ok ).length;
	console.log( `\n${ results.length - failed } из ${ results.length } проверок пройдено` );
	process.exit( failed ? 1 : 0 );
}

/**
 * Команда WP-CLI на стенде.
 *
 * @param {...string} args Аргументы команды.
 * @return {string} Вывод команды.
 */
function wp( ...args ) {
	return execFileSync( LOCAL, [ 'wp', ...args ], {
		encoding: 'utf8',
		env: { ...process.env, TRUST_DEV_DIR: DEV_DIR },
		stdio: [ 'ignore', 'pipe', 'pipe' ],
	} ).trim();
}

/** Очищает журнал ошибок WordPress. */
function clearLog() {
	if ( fs.existsSync( LOG ) ) {
		fs.writeFileSync( LOG, '' );
	}
}

/**
 * Проверяет, что журнал ошибок WordPress пуст.
 */
function checkLog() {
	const log = fs.existsSync( LOG ) ? fs.readFileSync( LOG, 'utf8' ).trim() : '';
	check( 'Журнал ошибок WordPress пуст', log === '', log.split( '\n' ).slice( 0, 3 ).join( ' | ' ) );
}

/**
 * Cookie выбора «только обязательные» (как после нажатия на плашке cookie, шаг 3.7): в тестах
 * плашка не закрывает низ страницы. Тест плашки (cookie.js) запускает браузер без неё.
 */
function consentCookie() {
	const value = { v: '1', necessary: true, analytics: false, marketing: false, choice: 'necessary', date: '2026-01-01T00:00:00.000Z' };
	return { name: 'trust_consent', value: encodeURIComponent( JSON.stringify( value ) ), url: URL };
}

/**
 * Запускает Chromium: у каждого нового контекста (и страницы browser.newPage) уже сделан выбор
 * cookie — consentCookie(). login() сохраняет этот выбор.
 *
 * @param {Object} options Параметры chromium.launch.
 */
async function launch( options = {} ) {
	const { chromium } = require( 'playwright' );
	const browser = await chromium.launch( options );
	const newContext = browser.newContext.bind( browser );
	browser.newContext = async ( opts ) => {
		const context = await newContext( opts );
		context.trustConsent = true;
		await context.addCookies( [ consentCookie() ] );
		return context;
	};
	browser.newPage = async ( opts ) => {
		const context = await browser.newContext( opts );
		const page = await context.newPage();
		page.on( 'close', () => context.close().catch( () => {} ) );
		return page;
	};
	return browser;
}

/**
 * Входит в админку.
 *
 * @param {import('playwright').Page} page     Страница.
 * @param {string}                    user     Логин.
 * @param {string}                    password Пароль.
 */
async function login( page, user = 'admin', password = 'admin' ) {
	await page.context().clearCookies();
	if ( page.context().trustConsent ) {
		await page.context().addCookies( [ consentCookie() ] );
	}
	await page.goto( `${ URL }/wp-login.php` );
	await page.fill( '#user_login', user );
	await page.fill( '#user_pass', password );
	await Promise.all( [ page.waitForNavigation(), page.click( '#wp-submit' ) ] );
}

/**
 * Собирает ошибки консоли и необработанные исключения страницы.
 *
 * @param {import('playwright').Page} page Страница.
 * @return {string[]} Массив, который пополняется по ходу теста.
 */
// Сообщения браузера не о теме: новые версии Chromium так отмечают обработчики unload в jQuery и
// редакторе самого WordPress (в коде темы unload нет).
const FOREIGN_CONSOLE = [ /^Permissions policy violation: unload is not allowed in this document\.$/ ];

function collectConsoleErrors( page ) {
	const errors = [];
	page.on( 'console', ( msg ) => msg.type() === 'error' && ! FOREIGN_CONSOLE.some( ( re ) => re.test( msg.text() ) ) && errors.push( `${ page.url() }: ${ msg.text() }` ) );
	page.on( 'pageerror', ( err ) => errors.push( `${ page.url() }: ${ err.message }` ) );
	return errors;
}

/**
 * Создаёт пользователя на стенде, если его ещё нет.
 *
 * @param {string} login Логин (он же пароль).
 * @param {string} role  Роль.
 */
function ensureUser( login, role ) {
	try {
		wp( 'user', 'get', login, '--field=ID' );
	} catch ( e ) {
		wp( 'user', 'create', login, `${ login }@example.test`, `--role=${ role }`, `--user_pass=${ login }`, '--quiet' );
	}
}

const REPO = path.join( __dirname, '..', '..' );
const THEME = path.join( REPO, 'wp-theme', 'trust' );

/**
 * Подменяет Google Fonts в HTML-экспортах макетов локальными шрифтами темы —
 * эталон и тема рисуются одними и теми же файлами шрифтов.
 *
 * @param {import('playwright').BrowserContext} context Контекст браузера.
 */
async function routeMockupFonts( context ) {
	const css = fs.readFileSync( path.join( THEME, 'assets/css/main.css' ), 'utf8' )
		.split( '\n' )
		.filter( ( line ) => line.startsWith( '@font-face' ) )
		.map( ( line ) => line.replace( /url\(\.\.\/fonts\//g, 'url(https://fonts.gstatic.com/local/' ) )
		.join( '\n' );
	const cors = { 'access-control-allow-origin': '*' };
	await context.route( 'https://fonts.googleapis.com/**', ( route ) => route.fulfill( { status: 200, contentType: 'text/css', headers: cors, body: css } ) );
	await context.route( 'https://fonts.gstatic.com/local/**', ( route ) => {
		const file = path.join( THEME, 'assets/fonts', path.basename( new globalThis.URL( route.request().url() ).pathname ) );
		return route.fulfill( { status: 200, contentType: 'font/woff2', headers: cors, body: fs.readFileSync( file ) } );
	} );
}

/**
 * Адрес HTML-экспорта макета (file://).
 *
 * @param {string} relative Путь от корня репозитория, например portfolio-blog-404/portfolio.html.
 */
function mockupUrl( relative ) {
	return 'file://' + path.join( REPO, relative );
}

/**
 * Сравнивает два PNG попиксельно, сохраняет картинку разницы.
 *
 * @param {string} a        Эталон.
 * @param {string} b        Тема.
 * @param {string} diffPath Куда сохранить разницу.
 * @return {number} Доля отличающихся пикселей, %.
 */
function comparePng( a, b, diffPath ) {
	const { PNG } = require( 'pngjs' );
	const pixelmatch = require( 'pixelmatch' );
	const imgA = PNG.sync.read( fs.readFileSync( a ) );
	const imgB = PNG.sync.read( fs.readFileSync( b ) );
	if ( imgA.width !== imgB.width || imgA.height !== imgB.height ) {
		lastCompare = { mockup: path.relative( OUT, a ), theme: path.relative( OUT, b ), diff: '', percent: 100, width: imgA.width, height: imgA.height, size: `${ imgA.width }×${ imgA.height } / ${ imgB.width }×${ imgB.height }` };
		return 100;
	}
	const diff = new PNG( { width: imgA.width, height: imgA.height } );
	const count = pixelmatch( imgA.data, imgB.data, diff.data, imgA.width, imgA.height, { threshold: 0.1 } );
	fs.writeFileSync( diffPath, PNG.sync.write( diff ) );
	const percent = ( 100 * count ) / ( imgA.width * imgA.height );
	lastCompare = { mockup: path.relative( OUT, a ), theme: path.relative( OUT, b ), diff: path.relative( OUT, diffPath ), percent, width: imgA.width, height: imgA.height };
	return percent;
}

/**
 * Правки макетов, согласованные с заказчиком после их экспорта (docs/inventory.md, раздел 12):
 * перед сравнением с темой они вносятся и в HTML-экспорт макета.
 * - Тексты: пункт меню «Сопровождение сайтов» переименован в «Поддержка сайтов».
 * - CSS по файлу макета: у «Вопрос-ответ» заголовок над вопросами на всех ширинах; у цифр
 *   первого экрана раздела значения прижаты к верху (на одной линии при подписи в две строки);
 *   H1 первых экранов — на всю ширину (у услуги и документа — отдельной строкой над текстом
 *   и кнопками, у вопросов — над текстом и формой).
 */
// Тексты, согласованные с заказчиком: [ было, стало, только в этих макетах (необязательно) ].
// Все цены сайта — в долларах (решение заказчика): в макетах услуг, блоков и портфолио ₽ → $.
const NOTICE_TEXT = 'Ответ — это не полноценный аудит сайта, это взгляд на ситуацию в вакууме с теми данными, которые вы описали. SEO-специалист при написании ответа может не учесть ряд критически важных факторов, которые в значительной мере могут изменить суть ответа, он не видит полную картину, а вы по незнанию могли не указать эти детали. Воспринимайте ответ не как инструкцию к исполнению, а как совет специалиста.';
const MOCKUP_TEXTS = [
	// Оповещение «Ответ — личное мнение автора…» — новый текст (правка заказчика к шагу 5.7).
	[ 'Ответ отражает личное мнение автора — SEO-специалиста [Бренд]. Его задача не провести аудит вашего сайта, а рассказать, как автор поступил бы сам, решая вашу задачу.', NOTICE_TEXT, [ 'seo-vopros/vopros-seo.html' ] ],
	[ 'Его задача не провести аудит вашего сайта, а рассказать, как автор поступил бы сам, решая вашу задачу.', NOTICE_TEXT, [ 'seo-vopros/otvet.html' ] ],
	[ 'Сопровождение сайтов', 'Поддержка сайтов' ],
	[ '₽', '$', [ 'seo-bloki/', 'seo-stranitsa/', 'portfolio-blog-404/', 'o-nas/' ] ],
	// Демо-телефон и WhatsApp — с кодом +1 (правка заказчика).
	[ '+7 (000) ', '+1 (000) ' ],
	// Отдел «Менеджеры» в «Команде» — тот же термин «Менеджмент», что в «Карьере».
	[ 'Менеджеры', 'Менеджмент', [ 'o-nas/komanda.html' ] ],
	// Кнопка окна звонка — «Связаться с нами» (правка заказчика к окну «Заказать обратный звонок»).
	[ 'Заказать обратный звонок', 'Связаться с нами' ],
	// Автор видеоотзыва: должность и компания — отдельные поля отзыва.
	[ '[должность, компания]', '[Должность], [Компания]', [ 'o-nas/otzyvy.html' ] ],
	// Cookie согласия в теме называется trust_consent (assets/js/cookie.js).
	[ 'cookie_consent', 'trust_consent', [ 'o-nas/politika-cookie.html' ] ],
];
const HERO_SECTION_CSS = `
	.dc-hero-box dl > div { justify-content: flex-end !important; }
	.dc-hero-in > div:first-child { max-width: none !important; }
	.dc-hero-in > div:first-child > p { max-width: 820px !important; }
`;
const HERO_DOCUMENT_CSS = `
	.dc-hero-in > div:first-child { display: contents !important; }
	.dc-hero-in > div:first-child > span { flex: 0 0 100% !important; max-width: max-content !important; margin-bottom: -12px !important; }
	.dc-hero-in > div:first-child > h1 { flex: 0 0 100% !important; margin-bottom: -12px !important; }
	.dc-hero-in > div:first-child > p { flex: 1 1 520px !important; min-width: 0 !important; }
	/* Доступность (шаг 4.15): номера содержания и подпись поля в примере согласия темнее — в макете
	   контраст 3,6 и 3,5 : 1 при норме 4,5 */
	.dc-toc a > span:first-child { color: #6E6499 !important; }
	figure.dc-noprint span[style*="#8A85A0"] { color: #6B6677 !important; }
`;
// Таблицы документов — блок «Таблица» WordPress в виде таблицы статьи (шаг 8.1, решение заказчика:
// эталон текста — статья блога, один вид для всех мест; assets/css/content.css): ширины колонок
// по тексту (заданных в макете процентов у блока нет), рамка 16 px, шапка лавандовая, код без
// плашки и без переноса; таблица уже 660 px — строки карточками внутри рамки, подписи — названия
// колонок моноширинным шрифтом.
const PROSE_TABLE_CSS = `
	div.dc-tablewrap { overflow-x: auto !important; border: 1px solid #E0D7F5 !important; border-radius: 16px !important; container-type: inline-size; }
	.dc-tablewrap .dc-table { min-width: 640px; font-size: 16px !important; line-height: 1.5 !important; }
	.dc-tablewrap .dc-table :is(th, td) { padding: 14px 18px !important; border: 0 !important; border-top: 1px solid #EFE8FF !important; }
	.dc-tablewrap .dc-table thead th { width: auto !important; border-top: 0 !important; background: #F3EEFF !important; color: #4C1D95 !important; font-size: 14px !important; }
	.dc-tablewrap .dc-table tr.dc-tgroup th { padding: 14px 18px 10px !important; font-size: 14px !important; }
	.dc-tablewrap .dc-table td:has(> code) { font-size: 14px !important; }
	.dc-tablewrap .dc-table td code { padding: 0 !important; border-radius: 0 !important; background: none !important; color: inherit !important; font-size: inherit !important; white-space: nowrap; overflow-wrap: normal !important; }
	@container (max-width: 660px) {
		.dc-tablewrap .dc-table { display: table !important; min-width: 0; }
		.dc-tablewrap .dc-table thead { display: none !important; }
		.dc-tablewrap .dc-table :is(tbody, tr, th, td) { display: block !important; }
		.dc-tablewrap .dc-table tbody tr { margin: 0 !important; padding: 14px 16px !important; border: 0 !important; border-top: 1px solid #EFE8FF !important; border-radius: 0 !important; background: none !important; }
		.dc-tablewrap .dc-table tbody tr:first-child { border-top: 0 !important; }
		.dc-tablewrap .dc-table tbody :is(th, td), .dc-tablewrap .dc-table td code { padding: 0 !important; border: 0 !important; white-space: normal; overflow-wrap: anywhere !important; }
		.dc-tablewrap .dc-table tbody th { margin-bottom: 6px; font-size: 15px !important; line-height: 1.5 !important; }
		.dc-tablewrap .dc-table td { grid-template-columns: none !important; gap: 0 !important; }
		.dc-tablewrap .dc-table tbody td + td { margin-top: 10px; }
		.dc-tablewrap .dc-table td[data-label]::before { display: block; margin-bottom: 2px; color: #6B6677 !important; font-family: 'JetBrains Mono', ui-monospace, Menlo, monospace; font-size: 12px !important; line-height: 1.5 !important; letter-spacing: 0.06em; text-transform: uppercase; }
		.dc-tablewrap .dc-table tbody tr.dc-tgroup { padding: 16px 16px 10px !important; background: #FBFAFF !important; }
		.dc-tablewrap .dc-table tbody tr.dc-tgroup th { margin: 0; padding: 0 !important; background: none !important; font-size: 15px !important; }
	}
`;
// Секция «заголовок — карточки — кнопка „Все …“» (template-parts/more-section.php; правка заказчика к
// «Похожим кейсам», так же «Другие ответы»): кнопка плоская (40 px), справа от заголовка; секция уже
// 600 px — кнопка под карточками во всю ширину.
const moreSectionCss = ( title ) => `
	section[aria-labelledby="${ title }"] { container-type: inline-size; }
	section[aria-labelledby="${ title }"] > div { display: grid !important; grid-template-columns: minmax(0, 1fr) auto; align-items: end; gap: 32px 20px !important; }
	section[aria-labelledby="${ title }"] > div > div:first-child { display: contents !important; }
	section[aria-labelledby="${ title }"] h2 { grid-row: 1; grid-column: 1; }
	section[aria-labelledby="${ title }"] > div > ul { grid-row: 2; grid-column: 1 / -1; }
	section[aria-labelledby="${ title }"] > div > div:first-child > a { grid-row: 1; grid-column: 2; justify-self: end; justify-content: center; min-height: 40px !important; padding: 0 16px !important; font-size: 14px !important; }
	@container (max-width: 600px) {
		section[aria-labelledby="${ title }"] > div { grid-template-columns: minmax(0, 1fr); }
		section[aria-labelledby="${ title }"] > div > div:first-child > a { grid-row: 3; grid-column: 1; justify-self: stretch; }
	}
`;
// Правка заказчика для всех макетов: отступы секций 64 / 56 / 48 px вместо 96 (--section-y в main.css).
const SECTION_SPACING_CSS = `
	/* Крошки всех страниц — в одну строку с прокруткой вбок, на телефоне до края экрана (правка
	   заказчика: сначала к ответу на вопрос, затем ко всем крошкам; main.css, раздел 11) */
	nav[aria-label="Хлебные крошки"] ol { flex-wrap: nowrap !important; overflow-x: auto !important; scrollbar-width: none !important; }
	nav[aria-label="Хлебные крошки"] ol > li { flex: none !important; white-space: nowrap !important; }
	@media (max-width: 640px) {
		nav[aria-label="Хлебные крошки"] ol { margin: 0 calc(-1 * clamp(20px, 4vw, 48px)) !important; padding: 0 clamp(20px, 4vw, 48px) !important; }
	}
	/* Полоса крошек ниже (правка заказчика; --crumbs-before / --crumbs-after в main.css): над строкой и
	   под ней 4 px вместо 28 и 20 (у крошек внутри первого экрана — вместо 28 и промежутка колонки) */
	div[style*="padding: 28px clamp(20px, 4vw, 48px) 20px"]:has(> nav[aria-label="Хлебные крошки"]) { padding-top: 4px !important; padding-bottom: 4px !important; }
	div[style*="gap: 28px"] > nav[aria-label="Хлебные крошки"][style*="margin: -12px 0"] { margin: -36px 0 -24px !important; }
	div[style*="gap: 22px"] > nav[aria-label="Хлебные крошки"][style*="margin: -12px 0"] { margin: -36px 0 -18px !important; }
	div[style*="gap: 32px"] > nav[aria-label="Хлебные крошки"][style*="margin: -12px 0"] { margin: -36px 0 -28px !important; }
	[style*="padding: 96px clamp(20px, 4vw, 48px)"], [style*="padding: 88px clamp(20px, 4vw, 48px)"] { padding-top: 64px !important; padding-bottom: 64px !important; }
	@media (max-width: 1100px) {
		[style*="padding: 96px clamp(20px, 4vw, 48px)"], [style*="padding: 88px clamp(20px, 4vw, 48px)"] { padding-top: 56px !important; padding-bottom: 56px !important; }
	}
	@media (max-width: 760px) {
		[style*="padding: 96px clamp(20px, 4vw, 48px)"], [style*="padding: 88px clamp(20px, 4vw, 48px)"] { padding-top: 48px !important; padding-bottom: 48px !important; }
	}
	/* «Главная мысль» (112 px) и «Картинка» (64 px) — отступ секции, как у всех блоков */
	[style*="padding: 112px clamp(20px, 4vw, 48px)"] { padding-top: 64px !important; padding-bottom: 64px !important; }
	@media (max-width: 1100px) {
		[style*="padding: 112px clamp(20px, 4vw, 48px)"] { padding-top: 56px !important; padding-bottom: 56px !important; }
		[style*="padding: 64px clamp(20px, 4vw, 48px)"] { padding-top: 56px !important; padding-bottom: 56px !important; }
	}
	@media (max-width: 760px) {
		[style*="padding: 112px clamp(20px, 4vw, 48px)"] { padding-top: 48px !important; padding-bottom: 48px !important; }
		[style*="padding: 64px clamp(20px, 4vw, 48px)"] { padding-top: 48px !important; padding-bottom: 48px !important; }
	}
	/* «Обсудим ваш проект» и «Задать вопрос» (в макетах 40–56 px) — тоже 64 / 56 / 48 */
	[style*="padding: clamp(40px, 6vw, 56px) clamp(20px, 4vw, 48px)"] { padding-top: 64px !important; padding-bottom: 64px !important; }
	@media (max-width: 1100px) {
		[style*="padding: clamp(40px, 6vw, 56px) clamp(20px, 4vw, 48px)"] { padding-top: 56px !important; padding-bottom: 56px !important; }
	}
	@media (max-width: 760px) {
		[style*="padding: clamp(40px, 6vw, 56px) clamp(20px, 4vw, 48px)"] { padding-top: 48px !important; padding-bottom: 48px !important; }
	}
	/* Подвал: сверху 40 px, на телефоне 32 (в макетах 72) */
	footer.dc-foot { padding-top: 40px !important; }
	@media (max-width: 760px) {
		footer.dc-foot { padding-top: 32px !important; }
	}
`;
// «Обсудим ваш проект» и «Задать вопрос»: раскладка на планшете и телефоне (правки заказчика) — как
// в dark-card.css: иконка и заголовок в строку, текст и пункты во всю ширину, примечание слева от кнопки;
// уже 560 px — кнопка во всю ширину; уже 370 px у «Задать вопрос» нет иконки.
const DARK_CARD_CSS = `
	section > div { container: dark-card / inline-size; }
	@container dark-card (max-width: 900px) {
		section > div > div > div:first-child { display: grid !important; flex: 1 1 100% !important; grid-template-columns: auto minmax(0, 1fr); align-items: center !important; gap: 12px 16px !important; }
		section > div > div > div:first-child > div { display: contents !important; }
		section > div > div > div:first-child > div > :not(h2) { grid-column: 1 / -1; }
		section > div > div > div:first-child p { max-width: none !important; }
		section h2 { text-wrap: wrap !important; }
		section > div > div > div:last-child { display: flex !important; flex: 1 1 100% !important; flex-direction: row !important; align-items: center !important; justify-content: space-between !important; gap: 12px 24px !important; max-width: none !important; }
		section > div > div > div:last-child > a { flex: 0 1 340px !important; order: 2; }
		section > div > div > div:last-child > p { flex: 1 1 auto !important; order: 1; max-width: 420px !important; }
	}
	@container dark-card (max-width: 560px) {
		section > div > div > div:last-child { flex-direction: column !important; align-items: stretch !important; }
		section > div > div > div:last-child > a, section > div > div > div:last-child > p { flex: none !important; order: 0; max-width: none !important; }
	}
`;
// «Что говорят клиенты» в портфолио — блок «Отзывы клиентов» (2 карточки): заголовок секции и
// шапка — как у всех блоков (в макете H2 26–40 px и 14 px от надзаголовка); на телефоне
// «Все отзывы» — после отзывов, справа, в 24 px от карточек (правка заказчика).
const PORTFOLIO_REVIEWS_CSS = `
	section[aria-labelledby="rev-title"] header { gap: 16px !important; max-width: none !important; }
	#rev-title { font-size: clamp(28px, 3.4vw, 44px) !important; text-wrap: wrap !important; }
	@media (max-width: 760px) {
		section[aria-labelledby="rev-title"] > div > div:first-child { display: contents !important; }
		section[aria-labelledby="rev-title"] > div > div:first-child > a { order: 1; align-self: flex-end; margin-top: -8px; }
	}
`;
// «Кейсы» в портфолио: отступы секции — как у всех блоков (в макете 72 и 88 px). Правки заказчика:
// «Смотреть кейс» — фиолетовая кнопка в правом нижнем углу карточки (у главного кейса крупнее:
// 52 px, у остальных 40 px); на телефоне список «Отрасль» — по ширине пунктов.
const PORTFOLIO_CASES_CSS = `
	#cases .dc-cases .dc-more { align-self: flex-end; min-height: 40px !important; padding: 0 16px; border-radius: 10px; background: #6D28D9; color: #FFFFFF !important; font-size: 14px !important; }
	#cases .dc-feat-body > span:last-child { align-self: flex-end !important; gap: 10px !important; min-height: 52px !important; padding: 0 26px !important; border-radius: 14px !important; font-size: 16px !important; }
	#cases .dc-feat-body > span:last-child svg { width: 18px; height: 18px; }
	@media (max-width: 640px) {
		#cases .dc-niche .dc-select { align-self: flex-start; width: auto !important; max-width: 100%; }
	}
	#cases { padding-top: 64px !important; padding-bottom: 64px !important; }
	@media (max-width: 1100px) {
		#cases { padding-top: 56px !important; padding-bottom: 56px !important; }
	}
	@media (max-width: 760px) {
		#cases { padding-top: 48px !important; padding-bottom: 48px !important; }
	}
`;
// Блоки страниц услуг (bloki-uslug/, шаг 4.19): отступ секции --sy по ширине экрана, как --section-y темы.
const BLOKI_USLUG_CSS = `
	:root { --sy: 64px; }
	@media (max-width: 1100px) { :root { --sy: 56px; } }
	@media (max-width: 760px) { :root { --sy: 48px; } }
	section[style*="padding: 96px 40px"], section[style*="padding: 72px 40px"], section[style*="padding: 56px 20px"] { padding: var(--sy) clamp(20px, 4vw, 48px) !important; }
	/* H2 — общий размер заголовков секций темы (--fs-h2); в макетах 44 / 36 / 28 px по ширине блока */
	section h2 { font-size: clamp(28px, 3.4vw, 44px) !important; }
`;
const MOCKUP_CSS = {
	// Кейс: у картинки графика рамка внутри размера (в макете картинка с рамкой шире колонки на 2 px).
	// Кейс (шаги 4.17, 5.8): первый экран — общая тёмная карточка первых экранов (hero.css): H1 на
	// всю ширину и того же размера, что у «Первого экрана раздела» (в макете кейса 28–48 px), между
	// текстом и цифрами 40 px (в макете 36), цифры прижаты к верху.
	'portfolio-blog-404/keys.html': HERO_SECTION_CSS + moreSectionCss( 'similar-title' ) + `
		section[aria-labelledby="result-title"] figure img { box-sizing: border-box !important; }
		.dc-hero-in { gap: 40px !important; }
		.dc-hero-in h1 { font-size: clamp(32px, 4.2vw, 52px) !important; line-height: 1.1 !important; text-wrap: wrap !important; }
	`,
	'portfolio-blog-404/portfolio.html': HERO_SECTION_CSS + PORTFOLIO_REVIEWS_CSS + PORTFOLIO_CASES_CSS,
	// 404 (шаг 5.9): первый экран — общая тёмная карточка (hero.css): отступы карточки и H1 — как у
	// всех первых экранов (в макете 32–64 px и H1 30–50 px); заголовки секций — общий H2 (28–44 px,
	// в макете 24–34); отступы секций — 64 / 56 / 48 (в макете 72 и 88); «Популярное в блоге» —
	// общая секция «Все …»: «Все статьи» — плоская кнопка с рамкой, строка про битую ссылку — во
	// всю ширину, в 36 px от карточек, как в макете.
	'portfolio-blog-404/404.html': moreSectionCss( 'pop-title' ) + `
		.dc-hero-in { padding: clamp(28px, 5vw, 56px) !important; }
		.dc-hero-in h1 { font-size: clamp(32px, 4.2vw, 52px) !important; line-height: 1.1 !important; }
		#go-title, #pop-title { font-size: clamp(28px, 3.4vw, 44px) !important; text-wrap: balance; }
		section[aria-labelledby="go-title"], section[aria-labelledby="pop-title"] { padding-top: 64px !important; padding-bottom: 64px !important; }
		section[aria-labelledby="pop-title"] > div > div:first-child > a { box-sizing: border-box; padding: 0 16px !important; border: 1.5px solid #6D28D9; border-radius: 12px; background: #FFFFFF; color: #5B21B6; line-height: 1.2; }
		section[aria-labelledby="pop-title"] > div > p { grid-column: 1 / -1; margin-top: 4px !important; }
		@media (max-width: 1100px) {
			section[aria-labelledby="go-title"], section[aria-labelledby="pop-title"] { padding-top: 56px !important; padding-bottom: 56px !important; }
		}
		@media (max-width: 760px) {
			section[aria-labelledby="go-title"], section[aria-labelledby="pop-title"] { padding-top: 48px !important; padding-bottom: 48px !important; }
		}
		@media (max-width: 640px) {
			.dc-hero-in { padding: 28px 20px !important; }
		}
	`,
	// Блоки «О компании» (шаг 4.10): шапка секции — как у всех блоков (H2 28–44 px, 16 px от
	// надзаголовка; в макете 26–40 px и 14 px).
	'o-nas/o-kompanii.html': HERO_SECTION_CSS + `
		main section:not(.dc-hero-sec) header { gap: 16px !important; }
		main section:not(.dc-hero-sec) header h2 { font-size: clamp(28px, 3.4vw, 44px) !important; }
		/* «Слово руководителя»: без «Познакомиться с командой»; подпись и кнопка строкой чуть ниже,
		   кнопка справа, на узком экране — под подписью, справа (правки заказчика) */
		section[aria-labelledby="ceo-title"] a[href="komanda.html"] { display: none !important; }
		section[aria-labelledby="ceo-title"] figure { display: grid !important; grid-template-columns: minmax(0, 1fr) auto; align-items: center; column-gap: 24px; }
		section[aria-labelledby="ceo-title"] figure > :not(figcaption, div) { grid-column: 1 / -1; justify-self: stretch; }
		section[aria-labelledby="ceo-title"] figure > svg { justify-self: start; }
		section[aria-labelledby="ceo-title"] figure > :is(figcaption, div) { margin-top: 14px; }
		section[aria-labelledby="ceo-title"] figure > div { justify-self: end; }
		@media (max-width: 600px) {
			section[aria-labelledby="ceo-title"] figure { grid-template-columns: minmax(0, 1fr); }
			section[aria-labelledby="ceo-title"] figure > div { grid-column: 1; margin-top: -6px; }
		}
		/* «Чем мы занимаемся»: значок и название в строку, текст и «Подробнее» под ними (правка заказчика) */
		.dc-svc { display: grid !important; grid-template-columns: 48px minmax(0, 1fr); grid-template-rows: auto auto 1fr; align-items: center; column-gap: 16px; }
		.dc-svc > h3 { margin: 0 !important; }
		.dc-svc > p { grid-column: 1 / -1; grid-row: 2; }
		.dc-svc > .dc-more { grid-column: 1 / -1; grid-row: 3; align-self: end; justify-self: start; margin-top: 0 !important; }
		@media (max-width: 560px) {
			.dc-svc { column-gap: 14px !important; }
		}
	`,
	'o-nas/komanda.html': HERO_SECTION_CSS + `
		main section:not(.dc-hero-sec) header { gap: 16px !important; }
		main section:not(.dc-hero-sec) header h2, #join-title { font-size: clamp(28px, 3.4vw, 44px) !important; }
		/* «Хотите в команду?» — отступы секции как у всех блоков (в макете 72 px) */
		section[aria-labelledby="join-title"] { padding-top: 64px !important; padding-bottom: 64px !important; }
		section[aria-labelledby="join-title"] > div > div:first-child { gap: 16px !important; }
		/* «Кто работает над проектом»: шапка во всю ширину; в главной карточке сверху «Ваш контакт»,
		   под ним значок и справа название (правки заказчика). «Команда по направлениям»: шапка во
		   всю ширину (правка заказчика) */
		section[aria-labelledby="roles-title"] header, section[aria-labelledby="staff-title"] header { max-width: none !important; }
		section[aria-labelledby="roles-title"] > div > div > div:first-child { display: grid !important; grid-template-columns: 52px minmax(0, 1fr); align-content: start; align-items: center; column-gap: 16px; }
		section[aria-labelledby="roles-title"] > div > div > div:first-child > span:nth-child(3) { grid-column: 1 / -1; grid-row: 1; }
		section[aria-labelledby="roles-title"] > div > div > div:first-child > span:nth-child(2) { grid-column: 1; grid-row: 2; }
		section[aria-labelledby="roles-title"] > div > div > div:first-child > h3 { grid-column: 2; grid-row: 2; }
		section[aria-labelledby="roles-title"] > div > div > div:first-child > p,
		section[aria-labelledby="roles-title"] > div > div > div:first-child > ul { grid-column: 1 / -1; }
		/* «Кто работает над проектом»: название роли справа от значка (правка заказчика) */
		section[aria-labelledby="roles-title"] > div > div > ul > li { display: grid !important; grid-template-columns: 44px minmax(0, 1fr); align-content: start; align-items: center; gap: 10px 14px !important; }
		section[aria-labelledby="roles-title"] > div > div > ul > li > h3 { margin: 0 !important; }
		section[aria-labelledby="roles-title"] > div > div > ul > li > p { grid-column: 1 / -1; }
		/* «Хотите в команду?»: на телефоне кнопки в одну строку (правка заказчика) */
		@media (max-width: 560px) {
			section[aria-labelledby="join-title"] > div > div:last-child { flex: 1 1 100% !important; flex-wrap: nowrap !important; gap: 8px !important; }
			section[aria-labelledby="join-title"] > div > div:last-child > a { flex: 1 1 auto; gap: 6px !important; min-width: 0; padding: 0 12px !important; font-size: 14px !important; justify-content: center; }
		}
		@media (max-width: 1100px) {
			section[aria-labelledby="join-title"] { padding-top: 56px !important; padding-bottom: 56px !important; }
		}
		@media (max-width: 760px) {
			section[aria-labelledby="join-title"] { padding-top: 48px !important; padding-bottom: 48px !important; }
		}
	`,
	// Блоки «Карьеры» (шаг 4.13): шапка секции — как у всех блоков (H2 28–44 px, 16 px от
	// надзаголовка; в макете 26–40 px и 14 px); у «Стажировки» отступы — как у всех секций (в
	// макете сверху 0: она идёт за белой секцией «Отбор»; при сверке блок снимается отдельно).
	'o-nas/karera.html': HERO_SECTION_CSS + `
		main section:not(.dc-hero-sec) header { gap: 16px !important; }
		main section:not(.dc-hero-sec) header h2, #resume-title { font-size: clamp(28px, 3.4vw, 44px) !important; }
		section[aria-labelledby="intern-title"] { padding-top: 64px !important; padding-bottom: 64px !important; }
		@media (max-width: 1100px) {
			section[aria-labelledby="intern-title"] { padding-top: 56px !important; padding-bottom: 56px !important; }
		}
		@media (max-width: 760px) {
			section[aria-labelledby="intern-title"] { padding-top: 48px !important; padding-bottom: 48px !important; }
		}
		/* Правки заказчика к 4.13. Первый экран: кнопки в одну строку, на узком экране — «Вакансии» */
		.dc-hero-in a[href="#vacancies"], .dc-hero-in a[href="#resume"] { white-space: nowrap; }
		@media (max-width: 560px) {
			.dc-hero-in div:has(> a[href="#vacancies"]) { gap: 8px !important; }
			.dc-hero-in a[href="#vacancies"], .dc-hero-in a[href="#resume"] { gap: 8px !important; padding: 0 16px !important; font-size: 15px !important; }
		}
		@media (max-width: 423px) {
			.dc-hero-in a[href="#vacancies"] { font-size: 0 !important; }
			.dc-hero-in a[href="#vacancies"]::before { content: "Вакансии"; font-size: 15px; }
		}
		/* «Условия»: шапка во всю ширину, значок и заголовок в строку, текст под ними */
		section[aria-labelledby="why-title"] header { max-width: none !important; }
		section[aria-labelledby="why-title"] li { display: grid !important; grid-template-columns: 48px minmax(0, 1fr); align-content: start; align-items: center; gap: 14px 16px !important; }
		section[aria-labelledby="why-title"] li > h3 { margin: 0 !important; }
		section[aria-labelledby="why-title"] li > p { grid-column: 1 / -1; }
		/* Вакансии: «Откликнуться» (46 px) у правого края, email под кнопкой */
		.dc-acc-panel > div:last-child { flex-direction: column !important; align-items: flex-end !important; gap: 10px !important; text-align: right; }
		.dc-acc-panel > div:last-child > a { gap: 8px !important; min-height: 46px !important; padding: 0 18px !important; border-radius: 12px !important; font-size: 15px !important; }
		.dc-acc-panel > div:last-child > span { line-height: 1.5; }
		/* Телефон: зарплата и стрелка — на одном уровне под названием и метками */
		@media (max-width: 640px) {
			.dc-acc-btn { display: grid !important; grid-template-columns: minmax(0, 1fr) auto; align-items: center !important; gap: 12px 16px !important; }
			.dc-acc-btn > span:first-child { display: contents !important; }
			.dc-acc-btn > span:first-child > span:first-child { grid-column: 1 / -1; }
			.dc-acc-btn > span:first-child > span:last-child { grid-column: 1; white-space: normal !important; }
			.dc-acc-btn > span:last-child { grid-column: 2; grid-row: 2; }
		}
		/* «Стажировка»: «Подать заявку» у правого края и под текстом (телефон, планшет) */
		section[aria-labelledby="intern-title"] a[href="#resume"] { margin-left: auto; }
		/* «Изнутри»: на узком экране «Вся команда» — после цитат, у правого края */
		@media (max-width: 760px) {
			section[aria-labelledby="voices-title"] > div > div:first-child { display: contents !important; }
			section[aria-labelledby="voices-title"] > div > ul { order: 1; }
			section[aria-labelledby="voices-title"] > div > div:first-child > a { order: 2; align-self: flex-end; }
		}
	`,
	'o-nas/kontakty.html': `
		.dc-hero-in > div:first-child { max-width: none !important; }
		.dc-hero-in > div:first-child > p { max-width: 760px !important; }
		/* Блоки «Контактов» (шаг 4.14): шапка секции — как у всех блоков (H2 28–44 px, 16 px от
		   надзаголовка; в макете 26–36 px и 14 px); у «Офиса» (узкая колонка) — как в макете */
		#dept-title, #form-title, #req-title { font-size: clamp(28px, 3.4vw, 44px) !important; line-height: 1.15 !important; }
		section[aria-labelledby="dept-title"] header, section[aria-labelledby="req-title"] > div > div:first-child > div:first-child { gap: 16px !important; }
		/* «Офис»: отступы секции — как у всех (в макете 72 px сверху и 0 снизу); без подписи-заглушки
		   «здесь будет Яндекс Карта» */
		section[aria-labelledby="office-title"] { padding-top: 64px !important; padding-bottom: 64px !important; }
		@media (max-width: 1100px) {
			section[aria-labelledby="office-title"] { padding-top: 56px !important; padding-bottom: 56px !important; }
		}
		@media (max-width: 760px) {
			section[aria-labelledby="office-title"] { padding-top: 48px !important; padding-bottom: 48px !important; }
		}
		.dc-map > span:last-child { display: none !important; }
		/* Правки заказчика к 4.14. «Кому написать»: шапка во всю ширину; значок и название в строку,
		   текст и контакты — под ними, контакты прижаты к низу */
		section[aria-labelledby="dept-title"] header { max-width: none !important; }
		section[aria-labelledby="dept-title"] li { display: grid !important; grid-template-columns: 44px minmax(0, 1fr); grid-template-rows: auto 1fr auto; align-items: center; gap: 0 14px !important; }
		section[aria-labelledby="dept-title"] li > h3 { margin: 0 !important; line-height: 1.3; }
		section[aria-labelledby="dept-title"] li > p { grid-column: 1 / -1; grid-row: 2; align-self: start; margin-top: 14px !important; }
		section[aria-labelledby="dept-title"] li > div { grid-column: 1 / -1; grid-row: 3; margin-top: 10px !important; }
		/* «Реквизиты»: кнопки «Скопировать» и «Скачать PDF»; уже 600 px — под таблицей, в одну строку */
		section[aria-labelledby="req-title"] button.dc-out, section[aria-labelledby="req-title"] a.dc-btn { font-size: 0 !important; white-space: nowrap; justify-content: center; }
		section[aria-labelledby="req-title"] button.dc-out::after { content: "Скопировать"; font-size: 15px; }
		section[aria-labelledby="req-title"] a.dc-btn::after { content: "Скачать PDF"; font-size: 15px; }
		@media (max-width: 599px) {
			section[aria-labelledby="req-title"] > div > div:first-child { display: contents !important; }
			section[aria-labelledby="req-title"] > div > div:first-child > div:last-child { order: 2; flex-wrap: nowrap !important; margin-top: -8px; }
			section[aria-labelledby="req-title"] > div > div:first-child > div:last-child > * { flex: 1 1 0; min-width: 0; padding: 0 12px !important; }
		}
		@media (max-width: 359px) {
			section[aria-labelledby="req-title"] button.dc-out svg, section[aria-labelledby="req-title"] a.dc-btn svg { display: none; }
		}
	`,
	'o-nas/otzyvy.html': HERO_SECTION_CSS + `
		main section:not(.dc-hero-sec) header { gap: 16px !important; }
		main section:not(.dc-hero-sec) h2 { font-size: clamp(28px, 3.4vw, 44px) !important; }
		/* «Кейс проекта» в макете у каждой карточки, в демо — только у отзывов, привязанных к кейсам */
		section[aria-labelledby="list-title"] a[href="#portfolio"] { display: none !important; }
	`,
	'o-nas/oferta.html': HERO_DOCUMENT_CSS,
	'o-nas/politika-cookie.html': HERO_DOCUMENT_CSS + PROSE_TABLE_CSS + `
		/* «Контакты» — «Список определений» карточкой: на телефоне поля 16 px, как у остальных карточек */
		@media (max-width: 640px) {
			section:has(#ck-s7) dl { padding: 6px 16px !important; }
		}
	`,
	// Списки определений-карточки в теме одинаковые: подписи 200 px (как «Контакты» в макете).
	'o-nas/soglasie-pd.html': HERO_DOCUMENT_CSS + PROSE_TABLE_CSS + `
		.dc-req dt { flex-basis: 200px !important; }
		/* Подписи карточек таблицы — названия колонок шапки (Trust\\Content::table()) */
		@container (max-width: 660px) {
			.dc-tablewrap .dc-table td:nth-child(2)::before { content: "Какие данные" !important; }
			.dc-tablewrap .dc-table td:nth-child(3)::before { content: "Где собираем" !important; }
			.dc-tablewrap .dc-table td:nth-child(4)::before { content: "Сколько храним" !important; }
		}
	`,
	'seo-blog/blog.html': `
		/* Список статей: отступы секций и H2 «Все статьи» — как у всех блоков (в макете 72 / 88 px
		   и H2 24–34 px) */
		main > section:first-of-type { padding-bottom: 64px !important; }
		section[aria-labelledby="all-title"] { padding-top: 40px !important; padding-bottom: 64px !important; }
		@media (max-width: 1100px) {
			main > section:first-of-type { padding-bottom: 56px !important; }
			section[aria-labelledby="all-title"] { padding-top: 32px !important; padding-bottom: 56px !important; }
		}
		@media (max-width: 760px) {
			main > section:first-of-type { padding-bottom: 48px !important; }
			section[aria-labelledby="all-title"] { padding-top: 32px !important; padding-bottom: 48px !important; }
		}
		#all-title { font-size: clamp(28px, 3.4vw, 44px) !important; }
		/* Правки заказчика: подзаголовок во всю ширину, «Все статьи» ближе к началу блока (сверху
		   40 / 32 / 32 px), кнопка главной статьи — в правом нижнем углу */
		main > section:first-of-type div:has(> h1) { max-width: none !important; }
		main > section:first-of-type a.dc-card > div:last-child > span:last-child { align-self: flex-end !important; }
	`,
	'portfolio-blog-404/rubrika.html': `
		/* Отступы секций и H2 — как у всех блоков (в макете 40 / 72 и 72 / 88 px, H2 24–34 px);
		   «Статьи рубрики» — ближе к началу блока, как «Все статьи» в блоге (правка заказчика) */
		main > section:first-of-type { padding-bottom: 64px !important; }
		section[aria-labelledby="list-title"] { padding-top: 40px !important; padding-bottom: 64px !important; }
		section[aria-labelledby="about-title"] { padding-top: 64px !important; padding-bottom: 64px !important; }
		@media (max-width: 1100px) {
			main > section:first-of-type { padding-bottom: 56px !important; }
			section[aria-labelledby="list-title"] { padding-top: 32px !important; padding-bottom: 56px !important; }
			section[aria-labelledby="about-title"] { padding-top: 56px !important; padding-bottom: 56px !important; }
		}
		@media (max-width: 760px) {
			main > section:first-of-type { padding-bottom: 48px !important; }
			section[aria-labelledby="list-title"] { padding-top: 32px !important; padding-bottom: 48px !important; }
			section[aria-labelledby="about-title"] { padding-top: 48px !important; padding-bottom: 48px !important; }
		}
		#list-title { font-size: clamp(28px, 3.4vw, 44px) !important; }
		/* Кнопка главной статьи — в правом нижнем углу (правка заказчика к главной статье блога) */
		main > section:first-of-type a.dc-card > div:last-child > span:last-child { align-self: flex-end !important; }
		/* Правки заказчика к рубрике: без «Ведёт рубрику», H1 и описание во всю ширину */
		main > section:first-of-type a[href="#author"] { display: none !important; }
		main > section:first-of-type div:has(> h1) { max-width: none !important; }
		/* «Новые / Популярные» ниже и шире */
		div[role="group"][aria-label="Сортировка"] { padding: 3px !important; border-radius: 12px !important; }
		div[role="group"][aria-label="Сортировка"] > button { display: inline-flex; align-items: center; justify-content: center; min-width: 132px; min-height: 34px !important; padding: 0 28px !important; border-radius: 9px !important; }
		/* «Не нашли ответ?»: заголовок справа от значка, текст под ними, кнопка в правом нижнем углу */
		.dc-ask { display: grid !important; grid-template-columns: auto minmax(0, 1fr); align-items: center !important; gap: 14px 16px !important; }
		.dc-ask > div:first-child, .dc-ask > div:first-child > div { display: contents !important; }
		.dc-ask > div:first-child > div > span:last-child, .dc-ask > a { grid-column: 1 / -1; }
		.dc-ask > a { justify-self: end; }
		/* …на компьютере кнопка — справа от текста */
		@media (min-width: 761px) {
			.dc-ask { grid-template-columns: auto minmax(0, 1fr) auto; column-gap: 16px !important; }
			.dc-ask > div:first-child > div > span:first-child { grid-column: 2 / -1; }
			.dc-ask > div:first-child > div > span:last-child { grid-column: 1 / 3; }
			.dc-ask > a { grid-column: 3; margin-left: 16px; }
		}
		/* На телефоне «Новые» и «Популярные» — во всю ширину блока */
		@media (max-width: 640px) {
			div[role="group"][aria-label="Сортировка"] { display: flex !important; width: 100%; box-sizing: border-box; }
			div[role="group"][aria-label="Сортировка"] > button { flex: 1 1 0; min-width: 0; padding: 0 12px !important; }
		}
		/* «О рубрике» — шириной как «Не нашли ответ?» */
		section[aria-labelledby="about-title"] > div { max-width: 1200px !important; }
	`,
	'seo-blog/avtor.html': `
		/* Отступы секций и H2 — как у всех блоков (в макете 40 / 80 и 72 / 88 px, H2 24–34 px);
		   «Статьи автора» — ближе к началу блока, как «Все статьи» в блоге (правка заказчика) */
		main > section:first-of-type { padding-bottom: 64px !important; }
		section[aria-labelledby="author-posts-title"] { padding-top: 40px !important; padding-bottom: 64px !important; }
		@media (max-width: 1100px) {
			main > section:first-of-type { padding-bottom: 56px !important; }
			section[aria-labelledby="author-posts-title"] { padding-top: 32px !important; padding-bottom: 56px !important; }
		}
		@media (max-width: 760px) {
			main > section:first-of-type { padding-bottom: 48px !important; }
			section[aria-labelledby="author-posts-title"] { padding-top: 32px !important; padding-bottom: 48px !important; }
		}
		#author-posts-title { font-size: clamp(28px, 3.4vw, 44px) !important; }
		/* Правки заказчика: от 641 px текст не переносится под фото; на телефоне — одной колонкой:
		   имя, плашка, фото во всю ширину, должность, соцсети 2 × 2, текст, темы, цифры */
		div:has(> .dc-author-side) { flex-wrap: nowrap !important; }
		.dc-author-side + div { flex: 1 1 0 !important; }
		@media (max-width: 640px) {
			div:has(> .dc-author-side) { flex-direction: column !important; align-items: stretch !important; gap: 20px !important; }
			.dc-author-side, .dc-author-side + div { display: contents !important; }
			#author-name { order: 1; }
			.dc-author-side + div > span:first-child { order: 2; margin-top: -10px; }
			.dc-author-side .dc-author-photo { order: 3; flex: none !important; width: 100% !important; max-width: 420px; }
			#author-name + p { order: 4; }
			.dc-author-side .dc-author-social { order: 5; }
			.dc-author-side + div > div:has(> p) { order: 6; }
			.dc-author-side + div > div:has(> ul) { order: 7; }
			.dc-author-side + div > dl { order: 8; }
			.dc-author-social ul { grid-template-columns: repeat(2, minmax(0, 1fr)) !important; }
			/* Фото, должность и цифры — по центру */
			.dc-author-side .dc-author-photo { margin-inline: auto !important; }
			#author-name + p { align-self: center !important; text-align: center; }
			.dc-author-side + div > dl { justify-content: center !important; }
			.dc-author-side + div > dl > div { align-items: center; text-align: center; }
		}
	`,
	'portfolio-blog-404/teg.html': `
		/* H1 и описание — во всю ширину (как у рубрики после правки заказчика); отступ под
		   материалами — как у всех блоков (в макете 96 px) */
		main > section:first-of-type div:has(> h1) { max-width: none !important; }
		main > div { padding-bottom: 64px !important; }
		@media (max-width: 1100px) {
			main > div { padding-bottom: 56px !important; }
		}
		@media (max-width: 760px) {
			main > div { padding-bottom: 48px !important; }
			/* Похожие теги на телефоне — одной строкой со свайпом до краёв карточки (правка заказчика, 7.1) */
			.dc-tag-side .dc-side-card > div:has(> .dc-tagl) { flex-wrap: nowrap !important; margin: 0 -18px; padding: 0 18px; overflow-x: auto; scrollbar-width: none; }
			.dc-tag-side .dc-tagl { flex: none; white-space: nowrap; }
		}
		/* Фильтр «Все / Статьи / Ответы» на телефоне — ближе к началу блока и одной строкой (правка заказчика, 7.1) */
		@media (max-width: 640px) {
			main > div { padding-top: 24px !important; }
			div[aria-label="Тип материалов"] { flex-wrap: nowrap !important; gap: 6px !important; }
			div[aria-label="Тип материалов"] > :is(a, button) { flex: none; gap: 6px !important; padding-left: 11px !important; padding-right: 11px !important; white-space: nowrap; }
		}
	`,
	'seo-vopros/otvet.html': moreSectionCss( 'more-title' ) + `
		/* Отступы секций и H2 — как у всех блоков (в макете у ответа снизу 88 px, у «Других ответов»
		   96 px, H2 24–36 px) */
		section[aria-labelledby="answer-title"], section[aria-labelledby="more-title"] { padding-bottom: 64px !important; }
		@media (max-width: 1100px) {
			section[aria-labelledby="answer-title"], section[aria-labelledby="more-title"] { padding-bottom: 56px !important; }
		}
		@media (max-width: 760px) {
			section[aria-labelledby="answer-title"], section[aria-labelledby="more-title"] { padding-bottom: 48px !important; }
		}
		#more-title { font-size: clamp(28px, 3.4vw, 44px) !important; line-height: 1.15 !important; }
		/* «Ответ — личное мнение автора»: заголовок справа от значка, текст под ними во всю ширину
		   (правка заказчика к «Оповещению») */
		article .dc-note { display: grid !important; grid-template-columns: auto minmax(0, 1fr); gap: 12px 16px !important; align-items: center !important; }
		article .dc-note > div { display: contents !important; }
		article .dc-note > div > p:last-child { grid-column: 1 / -1; }
		/* Текст ответа — как текст статьи (шаг 8.1, решение заказчика: эталон текста — статья блога;
		   assets/css/content.css): отступы между элементами, H3 22 px, маркеры — круглые точки,
		   «Как бы поступил я» — 52 px от текста, заголовок — размером с H2 текста (на телефоне 22 px) */
		.dc-ans-body { display: block !important; }
		.dc-ans-body > * { margin: 0 0 18px !important; }
		.dc-ans-body > p:has(+ ul) { margin-bottom: 14px !important; }
		.dc-ans-body > h3 { margin: 36px 0 14px !important; font-size: 22px !important; text-wrap: wrap !important; }
		.dc-ans-body > ul { gap: 10px !important; margin-bottom: 22px !important; }
		.dc-ans-body > ul > li { gap: 14px !important; }
		.dc-ans-body > ul > li > span[aria-hidden] { margin-top: 12px !important; border-radius: 999px !important; }
		.dc-ans-body > .dc-summary { margin: 52px 0 0 !important; }
		.dc-ans-body > .dc-summary > h3 { font-size: clamp(22px, 2.4vw, 28px) !important; }
	`,
	'seo-vopros/vopros-seo.html': `
		/* «Ответы SEO-специалистов»: отступы секции, шапка и H2 — как у всех блоков (в макете
		   72 / 96 px, 14 px от надзаголовка, H2 26–40 px) */
		#answers { padding-top: 64px !important; padding-bottom: 64px !important; }
		@media (max-width: 1100px) {
			#answers { padding-top: 56px !important; padding-bottom: 56px !important; }
		}
		@media (max-width: 760px) {
			#answers { padding-top: 48px !important; padding-bottom: 48px !important; }
		}
		#answers header { gap: 16px !important; }
		#answers-title { font-size: clamp(28px, 3.4vw, 44px) !important; }
		/* «Важно знать»: заголовок справа от значка, текст и ссылка под ними во всю ширину плашки
		   (правка заказчика) */
		section[aria-label="Важно знать"] .dc-note { display: grid !important; grid-template-columns: auto minmax(0, 1fr); gap: 14px 20px !important; align-items: center !important; }
		section[aria-label="Важно знать"] .dc-note > div { display: contents !important; }
		section[aria-label="Важно знать"] .dc-note > div > p { grid-column: 1 / -1; max-width: none !important; }
		@media (max-width: 420px) {
			section[aria-label="Важно знать"] .dc-note { column-gap: 14px !important; }
			section[aria-label="Важно знать"] .dc-note > span { width: 44px !important; height: 44px !important; border-radius: 12px !important; }
			section[aria-label="Важно знать"] .dc-note h2 { font-size: 18px !important; }
		}
		/* Форма под текстом (уже 1000 px) — текст во всю ширину карточки (правка заказчика) */
		@media (max-width: 999px) {
			.dc-ask-intro > p { max-width: none !important; }
		}
		.dc-ask-intro { display: contents !important; }
		.dc-ask-intro > span { grid-area: badge; justify-self: start; margin-bottom: -6px !important; }
		.dc-ask-intro > h1 { grid-area: title; margin-bottom: -6px !important; }
		.dc-ask-intro > p { grid-area: intro; }
		.dc-ask-in { grid-template-areas: "badge" "title" "intro" "form" "extra" !important; }
		@media (min-width: 1000px) {
			.dc-ask-in { grid-template-areas: "badge badge" "title title" "intro form" "extra form" !important; grid-template-rows: auto auto auto 1fr !important; }
			.dc-ask-intro > span, .dc-ask-intro > h1 { margin-bottom: 0 !important; }
		}
		@media (max-width: 640px) {
			.dc-ask-intro > span, .dc-ask-intro > h1 { margin-bottom: -8px !important; }
		}
	`,
	'seo-stranitsa/index.html': `
		main > section:has(h1) > div > div > div:first-child { display: contents !important; }
		main > section:has(h1) h1 { flex: 0 0 100% !important; margin: 0 0 -8px !important; }
		main > section:has(h1) h1 + p { flex: 1 1 520px !important; max-width: 780px !important; min-width: 0 !important; }
		main > section:has(h1) { padding-bottom: 48px !important; }
		@media (max-width: 1100px) {
			main > section:has(h1) { padding-bottom: 40px !important; }
		}
		@media (max-width: 760px) {
			main > section:has(h1) { padding-bottom: 32px !important; }
		}
		@media (max-width: 480px) {
			main > section:has(h1) h1 + p { font-size: 17px !important; }
			main > section:has(h1) div:has(> a[href="#order"]) { gap: 8px !important; }
			main > section:has(h1) a[href="#order"], main > section:has(h1) a[href="#calculator"] {
				min-height: 48px !important; padding: 0 14px !important; font-size: 14px !important; white-space: nowrap !important; box-sizing: border-box !important;
			}
		}
	`,
	// «С какими проблемами…»: шапка по левому краю во всю ширину, строки заголовка заполняют ширину (правки заказчика).
	'seo-bloki/07-problemy.html': `
		section > div > header { align-items: flex-start !important; max-width: none !important; text-align: left !important; margin: 0 !important; }
		section > div > header h2 { text-wrap: wrap !important; }
	`,
	// «Бриф — полный»: шапка по левому краю во всю ширину, от текста до формы 28 / 24 px, «таблетки»
	// одной ширины в обоих состояниях (правки заказчика).
	'seo-bloki/11a-brif-polnyy.html': `
		section > div { gap: 28px !important; }
		section > div > header { align-items: flex-start !important; text-align: left !important; }
		section > div > header h2 { text-wrap: wrap !important; }
		section > div > header p { max-width: none !important; }
		fieldset button[aria-pressed="false"] { padding: 0 28px !important; }
		@media (max-width: 760px) {
			section > div { gap: 24px !important; }
		}
	`,
	// «Калькулятор стоимости»: заголовок и вводный текст во всю ширину блока (как правки заказчика в других блоках).
	'seo-bloki/13-kalkulyator.html': `
		section > div > header { max-width: none !important; }
		section > div > header h2 { text-wrap: wrap !important; }
	`,
	// «Выбор тарифа»: заголовок и вводный текст во всю ширину блока, без рисунка справа (правка заказчика).
	'seo-bloki/01-tarify.html': `
		section > div > header { max-width: none !important; }
		section > div > header h2 { text-wrap: wrap !important; }
	`,
	// «Наши проекты в топе»: заголовок и вводный текст во всю ширину блока (правка заказчика).
	'seo-bloki/12-proekty-v-tope.html': `
		section > div > header { max-width: none !important; }
		section > div > header h2 { text-wrap: wrap !important; }
		/* Шапка таблицы — 12 px, подпись «Позиция в» без разрядки (ТЗ: текст не мельче 12 px; шаг 7.1) */
		thead th:first-child { font-size: 12px !important; }
		thead th > span { font-size: 12px !important; letter-spacing: 0 !important; }
	`,
	// «Карусель кейсов»: счётчик крупнее — 20 px (правка заказчика, в макете 14); на телефоне счётчика и стрелок нет.
	'seo-bloki/14-karusel-keysov.html': `
		span[aria-live] { min-width: 96px !important; font-size: 20px !important; }
		/* Заголовок и вводный текст — во всю ширину блока, до счётчика и стрелок (правка заказчика) */
		section header { max-width: none !important; }
		section header h2 { text-wrap: wrap !important; }
		/* На телефоне счётчика и стрелок нет (правка заказчика) */
		@media (max-width: 640px) {
			div:has(> span[aria-live]) { display: none !important; }
		}
	`,
	// «Отзывы клиентов»: заголовок и вводный текст во всю ширину блока (правка заказчика).
	'seo-bloki/15-otzyvy.html': `
		section > div > header { max-width: none !important; }
		section > div > header h2 { text-wrap: wrap !important; }
	`,
	'o-nas/blok-cta.html': DARK_CARD_CSS,
	'seo-vopros/blok-vopros.html': DARK_CARD_CSS + `
		@container dark-card (max-width: 370px) {
			section > div > div > div:first-child > span { display: none !important; }
			section > div > div > div:first-child h2 { grid-column: 1 / -1; }
		}
	`,
	// «Блок с текстом»: колонка 960 px (правка заказчика, в макете 760), строки заголовка заполняют колонку.
	'seo-bloki/03-tekst.html': `
		section > article { max-width: 960px !important; }
		section > article > h2 { text-wrap: wrap !important; }
		/* Текст — как текст статьи (шаг 8.1, решение заказчика: эталон текста — статья блога;
		   assets/css/content.css, набор .prose--section): отступы между элементами, H3 22 px,
		   маркеры — круглые точки, шаги — фиолетовые круги 34 px, цитата «С автором» — как в статье */
		section > article { display: block !important; }
		section > article > * { margin: 0 0 18px !important; }
		section > article > h2 { margin: 0 0 24px !important; }
		section > article > h3 { margin: 36px 0 14px !important; font-size: 22px !important; }
		section > article > ul { gap: 10px !important; margin-bottom: 22px !important; }
		section > article > ul > li { gap: 14px !important; }
		section > article > ul > li > span[aria-hidden] { margin-top: 12px !important; border-radius: 999px !important; }
		section > article > ol { gap: 20px !important; margin-bottom: 32px !important; }
		section > article > ol > li { min-height: 34px; }
		section > article > ol > li > span[aria-hidden] { width: 34px !important; height: 34px !important; background: #6D28D9 !important; font-size: 14px !important; line-height: 1 !important; }
		section > article > figure { margin-bottom: 24px !important; padding: clamp(24px, 4vw, 36px) !important; border-radius: 22px !important; gap: 18px !important; background: #F8F5FF !important; }
		section > article > figure > svg { width: 36px; height: 36px; }
		section > article > figure > figcaption { gap: 12px !important; }
		section > article > figure > figcaption > span:first-child { width: 40px !important; height: 40px !important; }
		section > article > figure > figcaption > span:first-child svg { width: 20px; height: 20px; }
		section > article > figure > figcaption > span:last-child { line-height: 1.3 !important; }
		section > article > figure > figcaption > span:last-child > span:first-child { font-size: 15px !important; }
		section > article > aside { margin: 8px 0 32px !important; }
		section > article > :last-child { margin-bottom: 0 !important; }
	`,
	'seo-bloki/10-vopros-otvet.html': `
		section > div { flex-direction: column !important; flex-wrap: nowrap !important; align-items: stretch !important; gap: 40px !important; }
		section > div > div:first-child { flex: none !important; max-width: 760px !important; }
		section > div > div:last-child { flex: none !important; }
		section > div > div:last-child p { max-width: 860px !important; box-sizing: border-box !important; }
	`,
	// Блоки страниц услуг (шаг 4.19): отступы секций 64 / 56 / 48 px и боковые — как у всех блоков
	// (clamp(20px, 4vw, 48px)); в макетах 96 / 72 / 56 и 40 / 20 px.
	'bloki-uslug/1.1-diagramma-oval.html': BLOKI_USLUG_CSS + `
		section[style*="padding: 96px 0"], section[style*="padding: 72px 0"], section[style*="padding: 56px 0"] { padding-top: var(--sy) !important; padding-bottom: var(--sy) !important; }
		section div[style*="max-width: 1280px"] { max-width: calc(1200px + 2 * clamp(20px, 4vw, 48px)) !important; padding-left: clamp(20px, 4vw, 48px) !important; padding-right: clamp(20px, 4vw, 48px) !important; }
	`,
	'bloki-uslug/2.1-drevo-uslug.html': BLOKI_USLUG_CSS,
	'bloki-uslug/3.1-tablica-uslug.html': BLOKI_USLUG_CSS,
};

/**
 * Вносит согласованные правки в открытый макет (только страницы file://, тему не трогает).
 * Повторный вызов безопасен; после перерисовки макета (клик по кнопке) — вызвать снова.
 *
 * @param {import('playwright').Page} page Страница.
 */
async function approveMockup( page ) {
	if ( ! page.url().startsWith( 'file://' ) ) {
		return;
	}
	await page.evaluate( ( { texts, css, common } ) => {
		const file = decodeURIComponent( location.pathname );
		const walker = document.createTreeWalker( document.body, NodeFilter.SHOW_TEXT );
		for ( let node = walker.nextNode(); node; node = walker.nextNode() ) {
			for ( const [ from, to, only ] of texts ) {
				if ( only && ! only.some( ( part ) => file.includes( part ) ) ) {
					continue;
				}
				if ( node.nodeValue.includes( from ) ) {
					node.nodeValue = node.nodeValue.split( from ).join( to );
				}
			}
		}
		if ( ! document.getElementById( 'trust-approved-css' ) ) {
			const style = document.createElement( 'style' );
			style.id = 'trust-approved-css';
			style.textContent = common + Object.entries( css ).filter( ( [ key ] ) => file.endsWith( key ) ).map( ( [ , rules ] ) => rules ).join( '\n' );
			document.head.appendChild( style );
		}
	}, { texts: MOCKUP_TEXTS, css: MOCKUP_CSS, common: SECTION_SPACING_CSS } );
	await page.evaluate( () => document.fonts.ready );
}

/**
 * Ждёт загрузки шрифтов и небольшой паузы для анимаций; в макете — согласованные правки.
 *
 * @param {import('playwright').Page} page Страница.
 */
async function settle( page ) {
	await page.evaluate( () => document.fonts.ready );
	await approveMockup( page );
	await page.waitForTimeout( 300 );
}

/**
 * Скрывает всё, что стоит на странице перед элементом (на всех уровнях вложенности),
 * чтобы элемент начинался с верха страницы. Так снимки темы и макета не расходятся
 * из-за дробных координат и сглаживания.
 *
 * @param {import('playwright').Page} page     Страница.
 * @param {string}                    selector Элемент.
 */
async function isolate( page, selector ) {
	await approveMockup( page );
	await page.evaluate( ( sel ) => {
		let el = document.querySelector( sel );
		// Блок — первым среди соседей: снимок блока сам по себе, без правила «два блока одного
		// фона подряд — у второго нет верхнего отступа» (оно проверяется отдельно).
		if ( el && el.previousElementSibling ) {
			el.parentElement.prepend( el );
		}
		// Рисунки справа от шапки секций — добавлены по просьбе заказчика, в макетах их нет: при
		// сверке не видны (место остаётся, шапка не сдвигается; сами рисунки проверяются отдельно).
		if ( 'file:' !== location.protocol ) {
			document.querySelectorAll( '.section-art' ).forEach( ( art ) => art.style.setProperty( 'visibility', 'hidden', 'important' ) );
		}
		while ( el && el !== document.body ) {
			let prev = el.previousElementSibling;
			while ( prev ) {
				prev.style.setProperty( 'display', 'none', 'important' );
				prev = prev.previousElementSibling;
			}
			el = el.parentElement;
		}
		window.scrollTo( 0, 0 );
	}, selector );
}

/**
 * Текущие значения настроек сайта (в виде, как их отдаёт SCF).
 *
 * @param {string[]} names Имена полей.
 * @return {Object} Имя поля => значение.
 */
function getSettings( names ) {
	const list = names.map( ( n ) => `'${ n }'` ).join( ',' );
	return JSON.parse( wp( 'eval', `$o = array(); foreach ( array( ${ list } ) as $n ) { $o[ $n ] = get_field( Trust\\Fields::key( Trust\\Settings::PREFIX, $n ), 'option' ); } echo wp_json_encode( $o );` ) );
}

/**
 * Записывает настройки сайта (для тестов: подставить данные и потом вернуть прежние).
 *
 * @param {Object} values Имя поля => значение.
 */
function setSettings( values ) {
	const b64 = Buffer.from( JSON.stringify( values ) ).toString( 'base64' );
	wp( 'eval', `foreach ( json_decode( base64_decode( '${ b64 }' ), true ) as $n => $v ) { update_field( Trust\\Fields::key( Trust\\Settings::PREFIX, $n ), $v, 'option' ); }` );
}

/**
 * Нажимает «Опубликовать» на классическом экране и ждёт перехода на страницу записи.
 * Если SCF не пропустил форму — ошибка с его сообщениями.
 *
 * @return {Promise<string>} ID сохранённой записи.
 */
async function publishPost( page ) {
	// Пока WordPress автосохраняет черновик, кнопка помечена disabled и нажатие игнорируется.
	for ( let attempt = 0; attempt < 3; attempt++ ) {
		await page.waitForFunction( () => ! document.querySelector( '#publish' ).classList.contains( 'disabled' ), null, { timeout: 15000 } );
		await page.click( '#publish' );
		try {
			await page.waitForURL( /post\.php\?post=\d+/, { timeout: 10000 } );
			await page.waitForLoadState( 'load' );
			return new globalThis.URL( page.url() ).searchParams.get( 'post' );
		} catch ( e ) {
			const messages = await page.locator( '.acf-notice.-error, .acf-error-message, .notice-error' ).allInnerTexts();
			if ( messages.length ) {
				throw new Error( `Запись не сохранилась: ${ messages.join( ' | ' ) }` );
			}
		}
	}
	throw new Error( 'Запись не сохранилась: нажатие «Опубликовать» не сработало три раза' );
}

/**
 * Сбрасывает лимиты частоты форм и просчётов стоимости (все тесты идут с одного адреса 127.0.0.1).
 */
function resetFormLimits() {
	wp( 'eval', "global $wpdb; foreach ( $wpdb->get_col( \"SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE '_transient_trust_form_rate_%' OR option_name LIKE '_transient_trust_estimate_rate_%'\" ) as $o ) { delete_transient( substr( $o, strlen( '_transient_' ) ) ); }" );
}

/**
 * Свежие токен и nonce форм (REST).
 *
 * @param {Object} headers Заголовки запроса.
 * @return {Promise<Object>} { token, nonce, cache }.
 */
async function formToken( headers = {} ) {
	const res = await fetch( `${ URL }/wp-json/trust/v1/forms/token`, { headers } );
	return { ...( await res.json() ), cache: res.headers.get( 'cache-control' ) || '' };
}

/**
 * Отправляет форму через REST.
 *
 * @param {string} type    Тип формы.
 * @param {Object} fields  Поля.
 * @param {Object} headers Заголовки запроса.
 * @return {Promise<Object>} { status, body, text }.
 */
async function postForm( type, fields, headers = {} ) {
	const data = new FormData();
	for ( const [ key, value ] of Object.entries( fields ) ) {
		data.append( key, value );
	}
	const res = await fetch( `${ URL }/wp-json/trust/v1/forms/${ type }`, { method: 'POST', body: data, headers } );
	const text = await res.text();
	let body = null;
	try {
		body = JSON.parse( text );
	} catch ( e ) {}
	return { status: res.status, body, text };
}

module.exports = {
	URL, DEV_DIR, LOG, OUT, REPO, THEME,
	launch, consentCookie,
	check, finish, wp, clearLog, checkLog, login, collectConsoleErrors, ensureUser,
	routeMockupFonts, mockupUrl, approveMockup, comparePng, settle, isolate, getSettings, setSettings, publishPost, resetFormLimits, formToken, postForm,
};
