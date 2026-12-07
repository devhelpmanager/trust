/**
 * Тест шага 5.7 — ответ на вопрос (single-question.php, макет seo-vopros/otvet.html) и письмо
 * спросившему при публикации ответа.
 *
 * Запуск: node wp-theme/tests/answer.js
 *
 * Демо: «Почему Яндекс не индексирует новые страницы каталога?» — ответ из макета (разделы H3,
 * схема для компьютера и телефона, ссылки на статьи, «Как бы поступил я»), «Статьи по теме» из
 * макета. Проверяет карточку вопроса (плашки, H1, текст вопроса, кто и когда спросил), ответ
 * специалиста (имя — ссылка на сотрудника, должность и стаж, дата, текст, картинка с версией для
 * телефона), оповещение «личное мнение» (одно, своё в тексте — без второго), «Статьи по теме»
 * (выбранные и подбор по тегам, без статей — без колонки), «Другие ответы» (близкие по тегам и
 * теме, затем новые), блок «Задать вопрос», QAPage, тексты из настроек, письмо спросившему
 * (один раз, отметка в поле, повторное сохранение и поле из формы его не трогают, без email и без
 * ответа — не уходит, ошибка почты — уйдёт при следующем сохранении, публикация по расписанию и
 * через REST редактора, свои тема и текст из настроек), раскладку 1280 / 768 / 390, ширины
 * 1440–280, совпадение с макетом на 1280 / 768 / 390 px, axe-core, консоль и журнал WordPress.
 */

const fs = require( 'fs' );
const path = require( 'path' );
const { launch, URL, DEV_DIR, OUT, check, finish, clearLog, checkLog, collectConsoleErrors, mockupUrl, comparePng, settle, isolate, wp, getSettings, setSettings } = require( './lib' );

const ANSWER = `${ URL }/seo/voprosy/pochemu-yandeks-ne-indeksiruet-novye-stranicy-kataloga/`;
const MOCK = 'seo-vopros/otvet.html';
const SETTINGS = [ 'tpl_answer_title', 'tpl_answer_more', 'answer_mail_subject', 'answer_mail_text' ];
const MU = path.join( DEV_DIR, 'wordpress/wp-content/mu-plugins' );
const FIXTURE = 'trust-test-notify.php';
const MARK = 'Тест 5.7';

const evalJson = ( php ) => JSON.parse( wp( 'eval', php ) );
const mails = () => evalJson( "echo wp_json_encode( get_option( 'trust_test_mails', array() ) );" );
const clearMails = () => wp( 'eval', "delete_option( 'trust_test_mails' ); delete_option( 'trust_test_mail_fail' );" );
const meta = ( id, key ) => wp( 'eval', `echo (string) get_post_meta( ${ id }, '${ key }', true );` );

/** Вопрос для проверок письма: [ID]. */
function makeQuestion( fields = {} ) {
	const f = { status: 'pending', email: 'reader@example.com', asker: 'Вера', content: '<!-- wp:paragraph --><p>Ответ специалиста.</p><!-- /wp:paragraph -->', date: '', ...fields };
	return Number( wp( 'eval', `
		$id = wp_insert_post( wp_slash( array( 'post_type' => 'question', 'post_status' => '${ f.status }', 'post_title' => '${ MARK } вопрос ' . wp_generate_password( 6, false ), 'post_content' => '${ f.content.replace( /'/g, "\\'" ) }'${ f.date ? `, 'post_date' => '${ f.date }'` : '' } ) ) );
		update_post_meta( $id, 'trust_asker', '${ f.asker }' );
		update_post_meta( $id, 'trust_asker_email', '${ f.email }' );
		update_post_meta( $id, 'trust_question', 'Текст вопроса.' );
		echo $id;
	` ) );
}

/** Состояние страницы ответа. */
function state( page ) {
	return page.evaluate( () => {
		const text = ( el ) => ( el ? el.textContent.replace( /\s+/g, ' ' ).trim() : null );
		const path = ( a ) => ( a ? new URL( a.href ).pathname : null );
		const body = document.querySelector( '.answer-text' );
		const source = document.querySelector( '.answer-text picture source' );
		return {
			crumbs: [ ...document.querySelectorAll( 'nav.breadcrumbs li' ) ].map( text ).filter( ( t ) => '/' !== t ),
			badges: [ text( document.querySelector( '.q-hero__badge' ) ), !! document.querySelector( '.q-hero__badge svg' ), ...[ ...document.querySelectorAll( '.q-hero__topic' ) ].map( text ) ],
			h1: [ ...document.querySelectorAll( 'h1' ) ].map( text ),
			question: [ ...document.querySelectorAll( '.q-hero__question p' ) ].map( text ),
			asker: [ text( document.querySelector( '.q-hero__avatar' ) ), text( document.querySelector( '.q-hero__name' ) ), text( document.querySelector( '.q-hero__date' ) ), document.querySelector( '.q-hero__date time' )?.getAttribute( 'datetime' ) ],
			label: [ document.querySelector( '.answer__label' )?.tagName, text( document.querySelector( '.answer__label' ) ) ],
			tags: [ ...document.querySelectorAll( '.answer__tags .answer__tag' ) ].map( ( a ) => [ text( a ), path( a ) ] ),
			tagsPlace: ( () => {
				const tags = document.querySelector( '.answer__tags' );
				return tags ? [ tags.parentElement.className, tags.previousElementSibling && tags.previousElementSibling.className, tags.parentElement.nextElementSibling.className, tags.getAttribute( 'aria-label' ) ] : null;
			} )(),
			expert: [ text( document.querySelector( '.answer__name' ) ), path( document.querySelector( 'a.answer__name' ) ), text( document.querySelector( '.answer__role' ) ), text( document.querySelector( '.answer__date' ) ), document.querySelector( '.answer__date time' )?.getAttribute( 'datetime' ), document.querySelector( '.answer__avatar' )?.tagName ],
			headings: body ? [ ...body.querySelectorAll( ':scope > h2, :scope > h3, .b-how__title' ) ].map( ( h ) => h.tagName + ':' + text( h ) ) : [],
			image: body && body.querySelector( '.b-image' ) ? {
				mobile: source ? source.getAttribute( 'media' ) + ' ' + /answer-excluded-mobile/.test( source.getAttribute( 'srcset' ) ) : null,
				alt: body.querySelector( '.b-image img' ).alt,
				caption: text( body.querySelector( '.b-image__caption' ) ),
				num: !! body.querySelector( '.b-image__num' ),
				current: body.querySelector( '.b-image img' ).currentSrc,
			} : null,
			links: body ? [ ...body.querySelectorAll( 'a:not([class])' ) ].map( ( a ) => [ text( a ), path( a ) ] ) : [],
			notices: [ ...document.querySelectorAll( '.answer .b-notice' ) ].map( ( n ) => [ text( n.querySelector( '.b-notice__title' ) ), text( n.querySelector( '.b-notice__text' ) ), !! n.querySelector( '.b-notice__more' ), n.parentElement.classList[ 0 ], n.classList.contains( 'is-in-text' ) ] ),
			aside: document.querySelector( '.answer-aside' ) ? {
				title: text( document.querySelector( '.answer-aside__title' ) ),
				labelled: document.querySelector( '.answer-aside' ).getAttribute( 'aria-labelledby' ),
				items: [ ...document.querySelectorAll( '.answer-aside__link' ) ].map( ( a ) => [ text( a.querySelector( '.answer-aside__rubric' ) ), text( a.querySelector( '.answer-aside__name' ) ), path( a ) ] ),
				more: [ text( document.querySelector( '.answer-aside__more' ) ), path( document.querySelector( '.answer-aside__more' ) ) ],
			} : null,
			more: document.querySelector( '.answer-more' ) ? {
				title: text( document.querySelector( '#more-title' ) ),
				all: [ text( document.querySelector( '.answer-more .more-grid__all' ) ), path( document.querySelector( '.answer-more .more-grid__all' ) ) ],
				cards: [ ...document.querySelectorAll( '.answer-more .b-answers__card' ) ].map( ( a ) => text( a.querySelector( 'h3' ) ) ),
			} : null,
			ask: document.querySelector( '.b-ask' ) ? [ text( document.querySelector( '.b-ask h2' ) ), path( document.querySelector( '.b-ask a' ) ) ] : null,
			graph: [ ...document.querySelectorAll( 'script[type="application/ld+json"]' ) ].flatMap( ( x ) => JSON.parse( x.textContent )[ '@graph' ] || [] ),
		};
	} );
}

/**
 * Сравнение снимков темы и макета.
 *
 * @param {import('playwright').Page} page Страница.
 * @param {Object}                    o    name, width, theme, mock, before(page), mockBefore(page).
 */
async function compare( page, o ) {
	const base = path.join( OUT, `answer-${ o.name }-${ o.width }` );
	await page.setViewportSize( { width: o.width, height: 900 } );
	await page.goto( ANSWER, { waitUntil: 'networkidle' } );
	await settle( page );
	await page.mouse.move( 0, 0 );
	await o.before( page );
	await isolate( page, o.theme );
	await page.waitForTimeout( 200 );
	await page.locator( o.theme ).first().screenshot( { path: `${ base }-theme.png` } );
	await page.goto( mockupUrl( MOCK ), { waitUntil: 'networkidle' } );
	await settle( page );
	await page.mouse.move( 0, 0 );
	await o.mockBefore( page );
	await isolate( page, o.mock );
	await page.waitForTimeout( 200 );
	await page.locator( o.mock ).first().screenshot( { path: `${ base }-mockup.png` } );
	const diff = comparePng( `${ base }-mockup.png`, `${ base }-theme.png`, `${ base }-diff.png` );
	check( `Макет ${ MOCK }, ${ o.name }, ${ o.width }px: совпадение (≤ 2 %)`, diff <= 2, `${ diff.toFixed( 2 ) } %` );
}

( async () => {
	clearLog();
	const browser = await launch();
	const page = await browser.newPage( { viewport: { width: 1280, height: 900 } } );
	const errors = collectConsoleErrors( page );
	const saved = getSettings( SETTINGS );
	const temp = [];
	fs.copyFileSync( path.join( __dirname, 'fixtures', FIXTURE ), path.join( MU, FIXTURE ) );
	try {
		wp( 'eval', `foreach ( get_posts( array( 'post_type' => 'question', 'post_status' => 'any', 'numberposts' => -1, 's' => '${ MARK }' ) ) as $p ) { wp_delete_post( $p->ID, true ); }` );
		const expect = evalJson( `
			$q = get_page_by_path( 'pochemu-yandeks-ne-indeksiruet-novye-stranicy-kataloga', OBJECT, 'question' );
			$path = static fn( $p ) => wp_parse_url( get_permalink( $p ), PHP_URL_PATH );
			$post = static fn( string $slug ) => get_page_by_path( $slug, OBJECT, 'post' );
			echo wp_json_encode( array(
				'id'      => $q->ID,
				'years'   => Trust\\Team::experience_line( (int) get_post_meta( $q->ID, 'trust_expert', true ) ),
				'related' => array_map( $path, array( $post( 'robots-txt-proverka' ), $post( 'stranicy-vypadayut-iz-indeksa' ), $post( 'karta-sayta-sitemap' ), $post( 'dubli-stranic' ) ) ),
				'blog'    => wp_parse_url( get_permalink( get_option( 'page_for_posts' ) ), PHP_URL_PATH ),
				'list'    => wp_parse_url( Trust\\Page_Types::url( 'questions' ), PHP_URL_PATH ),
				'sent'    => (string) get_post_meta( $q->ID, 'trust_answer_sent_at', true ),
				'tags'    => array_map( static fn( $t ) => array( $t->name, wp_parse_url( get_term_link( $t ), PHP_URL_PATH ) ), get_the_terms( $q->ID, 'post_tag' ) ),
			) );
		` );

		// ===== Карточка вопроса =====
		await page.goto( ANSWER, { waitUntil: 'networkidle' } );
		const s = await state( page );
		check( 'Крошки «Главная / SEO / Вопросы по SEO / вопрос»; плашки «Вопрос» (со значком) и тема «Индексация»; один H1 — вопрос',
			JSON.stringify( s.crumbs ) === JSON.stringify( [ 'Главная', 'SEO', 'Вопросы по SEO', 'Почему Яндекс не индексирует новые страницы каталога?' ] ) &&
				JSON.stringify( s.badges ) === JSON.stringify( [ 'Вопрос', true, 'Индексация' ] ) && JSON.stringify( s.h1 ) === JSON.stringify( [ 'Почему Яндекс не индексирует новые страницы каталога?' ] ),
			JSON.stringify( [ s.crumbs, s.badges, s.h1 ] ) );
		check( 'Текст вопроса — два абзаца; «А», «Анна», «вопрос задан 3 ноября 2026» (datetime 2026-11-03)',
			2 === s.question.length && /^Месяц назад добавили/.test( s.question[ 0 ] ) && /^Sitemap обновляется/.test( s.question[ 1 ] ) &&
				JSON.stringify( s.asker ) === JSON.stringify( [ 'А', 'Анна', 'вопрос задан 3 ноября 2026', '2026-11-03' ] ),
			JSON.stringify( [ s.question, s.asker ] ) );

		// ===== Ответ специалиста =====
		check( 'H2 «Ответ специалиста»; специалист — ссылка на его страницу, «должность · стаж», «ответ от 6 ноября 2026»; фото специалиста',
			JSON.stringify( s.label ) === JSON.stringify( [ 'H2', 'Ответ специалиста' ] ) &&
				JSON.stringify( s.expert ) === JSON.stringify( [ '[Имя Фамилия]', '/komanda/seo-senior/', `Старший SEO-специалист · ${ expect.years }`, 'ответ от 6 ноября 2026', '2026-11-06', 'IMG' ] ),
			JSON.stringify( s.expert ) );
		check( 'Правка заказчика: теги ответа (ссылки на страницы тегов) — сразу после автора и даты, перед текстом ответа',
			4 === s.tags.length && JSON.stringify( s.tags ) === JSON.stringify( expect.tags ) &&
				JSON.stringify( s.tagsPlace ) === JSON.stringify( [ 'answer__head', 'answer__date', 'answer-text prose', 'Теги ответа' ] ),
			JSON.stringify( [ s.tags, s.tagsPlace ] ) );
		check( 'Текст ответа: разделы H3 и итог «Как бы поступил я» (H3) — как в макете',
			JSON.stringify( s.headings ) === JSON.stringify( [ 'H3:1. Посмотрите, что Яндекс знает о новых страницах', 'H3:2. Если страниц нет даже среди исключённых', 'H3:3. Если страницы исключены — действуйте по причине', 'H3:Как бы поступил я' ] ),
			JSON.stringify( s.headings ) );
		check( 'Схема — блок «Картинка»: версия для телефона (до 600 px), alt, подпись без «Рис. N»',
			s.image && '(max-width: 600px) true' === s.image.mobile && /^Список исключённых страниц/.test( s.image.alt ) && /^Условная схема/.test( s.image.caption ) && ! s.image.num,
			JSON.stringify( s.image ) );
		check( 'Ссылки из ответа ведут на статьи блога',
			JSON.stringify( s.links ) === JSON.stringify( [ [ '«Robots.txt: как проверить файл и не закрыть сайт от поиска»', expect.related[ 0 ] ], [ '«Почему страницы выпадают из индекса и как это исправить»', expect.related[ 1 ] ] ] ),
			JSON.stringify( s.links ) );
		check( 'После ответа — оповещение «Ответ — личное мнение автора, а не аудит сайта» (тексты «Блоков по умолчанию», без ссылки; текст — правка заказчика); стоит в колонке текста (is-in-text)',
			1 === s.notices.length && 'Ответ — личное мнение автора, а не аудит сайта' === s.notices[ 0 ][ 0 ] && /^Ответ — это не полноценный аудит сайта, это взгляд на ситуацию в вакууме/.test( s.notices[ 0 ][ 1 ] ) && /как совет специалиста\.$/.test( s.notices[ 0 ][ 1 ] ) && ! s.notices[ 0 ][ 2 ] && 'answer__main' === s.notices[ 0 ][ 3 ] && s.notices[ 0 ][ 4 ],
			JSON.stringify( s.notices ) );

		// ===== Статьи по теме, другие ответы, «Задать вопрос» =====
		check( '«Статьи по теме из блога» — 4 статьи из поля (как в макете) с рубриками, «Все статьи блога» → блог',
			s.aside && 'Статьи по теме из блога' === s.aside.title && 'related-title' === s.aside.labelled &&
				JSON.stringify( s.aside.items.map( ( i ) => i[ 2 ] ) ) === JSON.stringify( expect.related ) && 'Технический аудит' === s.aside.items[ 0 ][ 0 ] &&
				JSON.stringify( s.aside.more ) === JSON.stringify( [ 'Все статьи блога', expect.blog ] ),
			JSON.stringify( s.aside ) );
		check( '«Другие ответы» — близкие по тегам и теме (как в макете), «Все вопросы и ответы» → страница вопросов',
			s.more && 'Другие ответы' === s.more.title && JSON.stringify( s.more.all ) === JSON.stringify( [ 'Все вопросы и ответы', expect.list ] ) &&
				JSON.stringify( s.more.cards ) === JSON.stringify( [ 'Нужно ли закрывать от индексации страницы фильтров?', 'Что делать с дублями страниц из-за UTM-меток?', 'Нужна ли карта сайта небольшому сайту?' ] ),
			JSON.stringify( s.more ) );
		check( 'Внизу — «Хотите бесплатно задать вопрос SEO-специалисту?» со ссылкой на страницу вопросов', s.ask && /^Хотите бесплатно задать вопрос/.test( s.ask[ 0 ] ) && expect.list === s.ask[ 1 ], JSON.stringify( s.ask ) );

		// ===== Микроразметка =====
		const qa = s.graph.find( ( n ) => 'QAPage' === n[ '@type' ] );
		const q = qa && qa.mainEntity;
		check( 'Микроразметка: QAPage → Question (вопрос, текст, дата, спросивший, 1 ответ) → acceptedAnswer (текст, дата, адрес, специалист — Person сотрудника)',
			q && 'Question' === q[ '@type' ] && 'Почему Яндекс не индексирует новые страницы каталога?' === q.name && /^Месяц назад/.test( q.text ) && '2026-11-03' === q.dateCreated &&
				'Анна' === q.author.name && 1 === q.answerCount && 'Answer' === q.acceptedAnswer[ '@type' ] && /^Анна, здравствуйте!/.test( q.acceptedAnswer.text ) &&
				'2026-11-06' === q.acceptedAnswer.dateCreated && /#answer-title$/.test( q.acceptedAnswer.url ) && /\/komanda\/seo-senior\/#person$/.test( q.acceptedAnswer.author[ '@id' ] ),
			JSON.stringify( q ).slice( 0, 400 ) );

		// ===== Подбор по тегам, без статей, своё оповещение =====
		const filters = evalJson( `
			$q = get_page_by_path( 'nuzhno-li-zakryvat-ot-indeksacii-stranicy-filtrov', OBJECT, 'question' );
			$tags = wp_get_post_terms( $q->ID, 'post_tag', array( 'fields' => 'ids' ) );
			$posts = Trust\\Answer_Page::related( $q );
			echo wp_json_encode( array( 'url' => get_permalink( $q ), 'field' => (array) get_post_meta( $q->ID, 'trust_related_posts', true ), 'all_share' => array_reduce( $posts, static fn( $ok, $p ) => $ok && (bool) array_intersect( $tags, wp_get_post_terms( $p->ID, 'post_tag', array( 'fields' => 'ids' ) ) ), true ), 'paths' => array_map( static fn( $p ) => wp_parse_url( get_permalink( $p ), PHP_URL_PATH ), $posts ) ) );
		` );
		await page.goto( filters.url, { waitUntil: 'networkidle' } );
		const f = await state( page );
		check( 'Поле статей пустое — «Статьи по теме» подбираются по общим тегам (до 4)',
			( ! filters.field.length || ! filters.field[ 0 ] ) && filters.all_share && filters.paths.length > 0 && filters.paths.length <= 4 && JSON.stringify( f.aside.items.map( ( i ) => i[ 2 ] ) ) === JSON.stringify( filters.paths ),
			JSON.stringify( [ filters, f.aside && f.aside.items ] ) );
		const bare = makeQuestion( { status: 'publish', email: '', content: '<!-- wp:paragraph --><p>Ответ.</p><!-- /wp:paragraph -->\n\n<!-- wp:trust/notice {"name":"trust/notice","data":{"title":"Своё оповещение","_title":"field_trust_block_notice_title","show_link":"0","_show_link":"field_trust_block_notice_show_link"},"mode":"preview"} /-->' } );
		temp.push( bare );
		await page.goto( `${ URL }/?p=${ bare }`, { waitUntil: 'networkidle' } );
		const b = await state( page );
		const bareWidth = await page.evaluate( () => [ Math.round( document.querySelector( '.answer__main' ).getBoundingClientRect().width ), Math.round( document.querySelector( '.answer__inner' ).getBoundingClientRect().width ) ] );
		check( 'Без тегов и статей — без колонки «Статьи по теме»; своё оповещение в тексте — второго нет; без специалиста и темы — без них',
			null === b.aside && 1 === b.notices.length && 'Своё оповещение' === b.notices[ 0 ][ 0 ] && 'answer-text' === b.notices[ 0 ][ 3 ] && b.notices[ 0 ][ 4 ] && null === b.expert[ 0 ] && 1 === b.badges.length - 1 && 800 === bareWidth[ 0 ],
			JSON.stringify( [ b.aside, b.notices, b.expert, b.badges, bareWidth ] ) );

		// ===== Тексты из настроек =====
		setSettings( { tpl_answer_title: 'Отвечает специалист', tpl_answer_more: 'Ещё ответы' } );
		await page.goto( ANSWER, { waitUntil: 'networkidle' } );
		const texts = await state( page );
		setSettings( { tpl_answer_title: '', tpl_answer_more: '' } );
		check( '«Тексты шаблонов»: заголовок ответа и «Другие ответы»', 'Отвечает специалист' === texts.label[ 1 ] && 'Ещё ответы' === texts.more.title, JSON.stringify( [ texts.label, texts.more.title ] ) );

		// ===== Письмо спросившему =====
		check( 'Демо-ответы без email спросившего — письма не было', '' === expect.sent, expect.sent );
		clearMails();
		const one = makeQuestion();
		temp.push( one );
		check( 'Вопрос «На утверждении» — письма нет', 0 === mails().length, JSON.stringify( mails() ) );
		wp( 'eval', `wp_update_post( array( 'ID' => ${ one }, 'post_status' => 'publish' ) );` );
		const first = mails();
		const link = wp( 'eval', `echo get_permalink( ${ one } );` );
		const title = wp( 'eval', `echo get_the_title( ${ one } );` );
		check( 'Ответ опубликован — одно письмо спросившему: тема «Ответ на ваш вопрос — [Бренд]», имя, вопрос и ссылка на ответ в тексте, простой текст, ответ на письмо — на email компании',
			1 === first.length && JSON.stringify( first[ 0 ].to ) === '["reader@example.com"]' && 'Ответ на ваш вопрос — [Бренд]' === first[ 0 ].subject &&
				first[ 0 ].message.startsWith( 'Здравствуйте, Вера!' ) && first[ 0 ].message.includes( `«${ title }»` ) && first[ 0 ].message.includes( link ) &&
				first[ 0 ].headers.includes( 'Content-Type: text/plain; charset=UTF-8' ) && first[ 0 ].headers.some( ( h ) => /^Reply-To: \S+@\S+$/.test( h ) ),
			JSON.stringify( first ) );
		const sentAt = meta( one, 'trust_answer_sent_at' );
		check( 'Отметка «Ссылка на ответ отправлена» — дата и время отправки', /^\d{2}\.\d{2}\.\d{4} \d{2}:\d{2}$/.test( sentAt ), sentAt );
		wp( 'eval', `wp_update_post( array( 'ID' => ${ one }, 'post_content' => '<!-- wp:paragraph --><p>Дополненный ответ.</p><!-- /wp:paragraph -->' ) ); update_field( Trust\\Fields::key( 'question', 'trust_answer_sent_at' ), '', ${ one } ); wp_update_post( array( 'ID' => ${ one } ) );` );
		check( 'Повторное сохранение ответа — второго письма нет; пустое поле из формы отметку не стирает',
			1 === mails().length && sentAt === meta( one, 'trust_answer_sent_at' ), JSON.stringify( [ mails().length, meta( one, 'trust_answer_sent_at' ) ] ) );

		clearMails();
		const noMail = makeQuestion( { email: '' } );
		const empty = makeQuestion( { content: '' } );
		temp.push( noMail, empty );
		wp( 'eval', `wp_update_post( array( 'ID' => ${ noMail }, 'post_status' => 'publish' ) ); wp_update_post( array( 'ID' => ${ empty }, 'post_status' => 'publish' ) );` );
		const quiet = mails().length;
		wp( 'eval', `wp_update_post( array( 'ID' => ${ empty }, 'post_content' => '<!-- wp:paragraph --><p>Ответ появился.</p><!-- /wp:paragraph -->' ) );` );
		check( 'Без email и с пустым ответом — письма нет; ответ дописан и сохранён — письмо ушло',
			0 === quiet && 1 === mails().length && '' === meta( noMail, 'trust_answer_sent_at' ) && '' !== meta( empty, 'trust_answer_sent_at' ),
			JSON.stringify( [ quiet, mails().length ] ) );

		clearMails();
		const failing = makeQuestion();
		temp.push( failing );
		wp( 'eval', `update_option( 'trust_test_mail_fail', '1' ); wp_update_post( array( 'ID' => ${ failing }, 'post_status' => 'publish' ) );` );
		const failed = [ meta( failing, 'trust_answer_sent_at' ), meta( failing, '_trust_answer_mail_lock' ) ];
		wp( 'eval', `delete_option( 'trust_test_mail_fail' ); wp_update_post( array( 'ID' => ${ failing } ) );` );
		check( 'Почта не отправила письмо — отметки нет; следующее сохранение ответа отправляет его',
			'' === failed[ 0 ] && '' === failed[ 1 ] && 2 === mails().length && '' !== meta( failing, 'trust_answer_sent_at' ),
			JSON.stringify( [ failed, mails().length ] ) );

		clearMails();
		const future = makeQuestion( { status: 'future', date: '2030-01-01 10:00:00' } );
		temp.push( future );
		const beforeCron = mails().length;
		wp( 'eval', `wp_publish_post( ${ future } );` );
		check( 'Публикация по расписанию — письмо уходит в момент публикации', 0 === beforeCron && 1 === mails().length, JSON.stringify( [ beforeCron, mails().length ] ) );

		clearMails();
		setSettings( { answer_mail_subject: '{brand}: ответ для {name}', answer_mail_text: 'Привет, {name}! Ваш вопрос «{question}» разобран.' } );
		const rest = makeQuestion( { asker: 'Олег' } );
		temp.push( rest );
		const restStatus = wp( 'eval', `
			$admin = get_users( array( 'role' => 'administrator', 'number' => 1 ) );
			wp_set_current_user( $admin[0]->ID );
			$r = new WP_REST_Request( 'POST', '/wp/v2/question/${ rest }' );
			$r->set_param( 'status', 'publish' );
			echo rest_do_request( $r )->get_status();
		` );
		setSettings( { answer_mail_subject: '', answer_mail_text: '' } );
		const custom = mails();
		const restLink = wp( 'eval', `echo get_permalink( ${ rest } );` );
		check( 'Публикация из редактора блоков (REST) — письмо; свои тема и текст из «Настроек → Формы»; без {link} ссылка добавляется в конце',
			'200' === restStatus && 1 === custom.length && '[Бренд]: ответ для Олег' === custom[ 0 ].subject && custom[ 0 ].message.startsWith( 'Привет, Олег! Ваш вопрос «' ) && custom[ 0 ].message.trim().endsWith( restLink ),
			JSON.stringify( [ restStatus, custom ] ) );
		wp( 'eval', `foreach ( array( ${ temp.join( ',' ) } ) as $id ) { wp_delete_post( $id, true ); }` );
		temp.length = 0;

		// ===== Правки заказчика: колонка под шапкой, картинки без растяжения, крошки в строку =====
		await page.setViewportSize( { width: 1280, height: 900 } );
		await page.goto( ANSWER, { waitUntil: 'networkidle' } );
		const stick = async ( y ) => {
			await page.evaluate( ( to ) => window.scrollTo( 0, to ), y );
			await page.waitForTimeout( 700 );
			return page.evaluate( () => [ Math.round( document.querySelector( '.answer-aside' ).getBoundingClientRect().top ), Math.round( document.querySelector( '.site-header' ).getBoundingClientRect().bottom ), document.querySelector( '.site-header' ).classList.contains( 'is-compact' ) ] );
		};
		await stick( 1200 );
		const down = await stick( 1500 );
		const up = await stick( 1300 );
		check( 'Колонка «Статьи по теме» под шапкой: прокрутка вниз — под полосой меню, вверх (шапка целиком) — опускается под шапку, не закрыта',
			down[ 2 ] && down[ 0 ] - down[ 1 ] === 24 && ! up[ 2 ] && up[ 0 ] - up[ 1 ] === 24,
			JSON.stringify( [ down, up ] ) );

		const small = path.join( OUT, 'answer-small.jpg' );
		await page.setViewportSize( { width: 300, height: 200 } );
		await page.setContent( '<body style="margin:0;background:linear-gradient(90deg,#6D28D9,#F3EEFF)"></body>' );
		await page.screenshot( { path: small, type: 'jpeg' } );
		const img = Number( wp( 'media', 'import', small, '--porcelain' ) );
		const imgUrl = wp( 'eval', `echo wp_get_attachment_url( ${ img } );` );
		const coreImage = `<!-- wp:image {"id":${ img },"sizeSlug":"full"} --><figure class="wp-block-image size-full"><img src="${ imgUrl }" alt="Маленькая картинка" class="wp-image-${ img }"/></figure><!-- /wp:image -->`;
		const smallQ = makeQuestion( { status: 'publish', email: '', content: '' } );
		temp.push( smallQ );
		wp( 'eval', `wp_update_post( array( 'ID' => ${ smallQ }, 'post_content' => wp_slash( Trust\\Blocks::serialize( 'image', array( 'image' => ${ img }, 'number' => '0', 'alt' => 'Маленькая картинка' ) ) . "\n\n" . '${ coreImage }' ) ) );` );
		const smallPost = Number( wp( 'eval', `echo wp_insert_post( wp_slash( array( 'post_type' => 'post', 'post_status' => 'publish', 'post_title' => '${ MARK } статья с картинкой', 'post_content' => '${ coreImage }' ) ) );` ) );
		await page.setViewportSize( { width: 1280, height: 900 } );
		await page.goto( `${ URL }/?p=${ smallQ }`, { waitUntil: 'networkidle' } );
		const sizes = await page.evaluate( () => [ ...document.querySelectorAll( '.answer-text img' ) ].map( ( i ) => Math.round( i.getBoundingClientRect().width ) ).concat( Math.round( document.querySelector( '.answer-text .b-image__frame' ).getBoundingClientRect().width ) ) );
		// Правка заказчика: и «Картинка», и «Изображение» в тексте ответа открываются на весь экран
		// (мышью и с клавиатуры), окно закрывается Esc.
		const zoom = [];
		for ( const [ sel, key ] of [ [ '.answer-text .b-image img', false ], [ '.answer-text .wp-block-image img', false ], [ '.answer-text .wp-block-image img', true ] ] ) {
			if ( key ) {
				await page.focus( sel );
				await page.keyboard.press( 'Enter' );
			} else {
				await page.click( sel );
			}
			await page.waitForTimeout( 200 );
			zoom.push( await page.evaluate( ( s ) => {
				const d = document.querySelector( 'dialog.lightbox' );
				const im = document.querySelector( s );
				return [ !! ( d && d.open ), d ? d.querySelector( '.lightbox__img' ).getAttribute( 'src' ).split( '/' ).pop() : '', im.closest( 'a' ) ? 'link' : [ im.classList.contains( 'is-zoomable' ), im.getAttribute( 'role' ), getComputedStyle( im ).cursor ].join( ' ' ) ];
			}, sel ) );
			await page.keyboard.press( 'Escape' );
			await page.waitForTimeout( 150 );
			zoom[ zoom.length - 1 ].push( await page.evaluate( () => ! document.querySelector( 'dialog.lightbox' ).open ) );
		}
		const file = imgUrl.split( '/' ).pop();
		check( 'Клик по картинке в тексте ответа открывает её на весь экран: блок «Картинка» и блок «Изображение» (мышью и Enter), Esc закрывает',
			zoom.every( ( z ) => z[ 0 ] && z[ 1 ] === file && z[ 3 ] ) && 'link' === zoom[ 0 ][ 2 ] && 'true button zoom-in' === zoom[ 1 ][ 2 ],
			JSON.stringify( zoom ) );
		await page.goto( `${ URL }/?p=${ smallPost }`, { waitUntil: 'networkidle' } );
		const postSize = await page.evaluate( () => Math.round( document.querySelector( '.post-text .wp-block-image img' ).getBoundingClientRect().width ) );
		await page.goto( ANSWER, { waitUntil: 'networkidle' } );
		const bigSize = await page.evaluate( () => [ Math.round( document.querySelector( '.answer-text .b-image img' ).getBoundingClientRect().width ), Math.round( document.querySelector( '.answer-text' ).getBoundingClientRect().width ) ] );
		wp( 'eval', `wp_delete_post( ${ smallPost }, true ); wp_delete_attachment( ${ img }, true );` );
		check( 'Маленькая картинка (300 px) не растягивается: «Картинка» (рамка по картинке) и «Изображение» в ответе и в статье — своего размера; большая — по ширине колонки',
			JSON.stringify( sizes ) === JSON.stringify( [ 300, 300, 302 ] ) && 300 === postSize && bigSize[ 0 ] === bigSize[ 1 ] - 2,
			JSON.stringify( [ sizes, postSize, bigSize ] ) );

		await page.setViewportSize( { width: 390, height: 900 } );
		await page.goto( ANSWER, { waitUntil: 'networkidle' } );
		const crumbs = await page.evaluate( () => {
			const list = document.querySelector( 'nav.breadcrumbs .breadcrumbs__list' );
			const items = [ ...list.children ];
			const current = list.querySelector( '.breadcrumbs__item--current' );
			const box = list.getBoundingClientRect();
			return {
				lines: new Set( items.map( ( li ) => {
					const r = li.getBoundingClientRect();
					return Math.round( ( r.top + r.bottom ) / 2 );
				} ) ).size,
				scroll: list.scrollWidth > list.clientWidth,
				start: list.scrollLeft,
				home: list.querySelector( 'a' ).getBoundingClientRect().left >= box.left,
				full: current.scrollWidth <= current.clientWidth + 1,
				edges: [ Math.round( box.left ), Math.round( box.right ) ],
			};
		} );
		check( 'Правка заказчика: крошки ответа на телефоне — одна строка, вопрос целиком, строка прокручивается вбок до края экрана, сначала видно «Главная»',
			1 === crumbs.lines && crumbs.scroll && 0 === crumbs.start && crumbs.home && crumbs.full && 0 === crumbs.edges[ 0 ] && 390 === crumbs.edges[ 1 ],
			JSON.stringify( crumbs ) );

		// ===== Раскладка =====
		const layout = {};
		for ( const width of [ 1280, 768, 390 ] ) {
			await page.setViewportSize( { width, height: 900 } );
			await page.goto( ANSWER, { waitUntil: 'networkidle' } );
			layout[ width ] = await page.evaluate( () => {
				const r = ( sel ) => document.querySelector( sel ).getBoundingClientRect();
				const main = r( '.answer__main' );
				const aside = r( '.answer-aside' );
				return {
					aside: aside.left >= main.right ? 'right' : ( aside.top >= main.bottom ? 'below' : 'other' ),
					sticky: getComputedStyle( document.querySelector( '.answer-aside' ) ).position,
					art: 'none' !== getComputedStyle( document.querySelector( '.q-hero__art' ) ).display,
					card: [ Math.round( r( '.q-hero__card' ).width ), getComputedStyle( document.querySelector( '.q-hero__card' ) ).borderTopLeftRadius ],
					main: Math.round( main.width ),
					cols: new Set( [ ...document.querySelectorAll( '.answer-more .b-answers__item' ) ].map( ( li ) => Math.round( li.getBoundingClientRect().left ) ) ).size,
					image: document.querySelector( '.answer-text .b-image img' ).currentSrc,
				};
			} );
		}
		check( '1280 px: рисунок в карточке вопроса, ответ 800 px, «Статьи по теме» справа и едут со страницей, «Другие ответы» в 3 колонки',
			layout[ 1280 ].art && 800 === layout[ 1280 ].main && 'right' === layout[ 1280 ].aside && 'sticky' === layout[ 1280 ].sticky && 3 === layout[ 1280 ].cols && ! /mobile/.test( layout[ 1280 ].image ),
			JSON.stringify( layout[ 1280 ] ) );
		check( '768 px: без рисунка, «Статьи по теме» под ответом', ! layout[ 768 ].art && 'below' === layout[ 768 ].aside && 'static' === layout[ 768 ].sticky, JSON.stringify( layout[ 768 ] ) );
		check( '390 px: карточка вопроса во всю ширину экрана без скругления, схема — версия для телефона, ответы — одна колонка',
			390 === layout[ 390 ].card[ 0 ] && '0px' === layout[ 390 ].card[ 1 ] && /answer-excluded-mobile/.test( layout[ 390 ].image ) && 1 === layout[ 390 ].cols,
			JSON.stringify( layout[ 390 ] ) );

		// ===== Сверка с макетом =====
		// Фото специалиста в демо (в макете инициалы), должность и стаж — из демо: при сверке — как в
		// макете; новый текст оповещения (правка заказчика) подставлен в макет. «Читать ответ» в карточках — по месту
		// (правка заказчика к 4.18) — при сверке подписи скрыты в обоих. Колонка «Статьи по теме»
		// при сверке не едет.
		const fixAnswer = ( p ) => p.evaluate( () => {
			const style = document.createElement( 'style' );
			// Теги ответа — правка заказчика, в макете их нет: при сверке скрыты.
			style.textContent = '.answer-aside { position: static !important; } .answer__tags { display: none !important; }';
			document.head.append( style );
			const photo = document.querySelector( '.answer__avatar' );
			if ( 'IMG' === photo.tagName ) {
				const span = document.createElement( 'span' );
				span.className = 'answer__avatar';
				span.textContent = 'ИФ';
				photo.replaceWith( span );
			}
			document.querySelector( '.answer__role' ).textContent = '[Должность] · опыт в SEO — [N] лет';
		} );
		for ( const width of [ 1280, 768, 390 ] ) {
			await compare( page, {
				name: 'question', width, theme: '.q-hero', mock: 'section.dc-q-sec',
				before: async () => {},
				mockBefore: async () => {},
			} );
			await compare( page, {
				name: 'answer', width, theme: '.answer', mock: 'section[aria-labelledby="answer-title"]',
				before: fixAnswer,
				mockBefore: ( p ) => p.addStyleTag( { content: '.dc-aside { position: static !important; }' } ),
			} );
			await compare( page, {
				name: 'more', width, theme: '.answer-more', mock: 'section[aria-labelledby="more-title"]',
				before: ( p ) => p.addStyleTag( { content: '.b-answers__more { visibility: hidden !important; }' } ),
				mockBefore: ( p ) => p.addStyleTag( { content: '.dc-qa-more { visibility: hidden !important; }' } ),
			} );
		}

		// ===== Ширины, доступность, консоль =====
		const overflow = [];
		for ( const w of [ 1440, 1280, 1024, 768, 600, 390, 320, 280 ] ) {
			await page.setViewportSize( { width: w, height: 800 } );
			await page.goto( ANSWER, { waitUntil: 'networkidle' } );
			if ( await page.evaluate( () => document.documentElement.scrollWidth > window.innerWidth ) ) {
				overflow.push( w );
			}
		}
		check( 'Ширины 1440–280: без прокрутки вбок', 0 === overflow.length, overflow.join( ', ' ) );
		for ( const width of [ 1280, 390 ] ) {
			await page.setViewportSize( { width, height: 900 } );
			await page.goto( ANSWER, { waitUntil: 'networkidle' } );
			await page.addScriptTag( { path: require.resolve( 'axe-core' ) } );
			const axe = await page.evaluate( async () => ( await window.axe.run( document, { resultTypes: [ 'violations' ] } ) ).violations.filter( ( v ) => [ 'critical', 'serious' ].includes( v.impact ) ).map( ( v ) => `${ v.id }: ${ v.nodes.map( ( n ) => n.target.join( ' ' ) ).slice( 0, 3 ).join( ', ' ) }` ) );
			check( `axe, ${ width }px: нет нарушений critical/serious`, 0 === axe.length, axe.join( ' | ' ) );
		}
		check( 'Консоль браузера без ошибок', 0 === errors.length, errors.slice( 0, 3 ).join( ' | ' ) );
	} finally {
		if ( temp.length ) {
			wp( 'eval', `foreach ( array( ${ temp.join( ',' ) } ) as $id ) { wp_delete_post( $id, true ); }` );
		}
		clearMails();
		setSettings( Object.fromEntries( SETTINGS.map( ( n ) => [ n, saved[ n ] || '' ] ) ) );
		fs.rmSync( path.join( MU, FIXTURE ), { force: true } );
	}
	checkLog();
	await browser.close();
	finish();
} )().catch( ( e ) => {
	console.error( e );
	fs.rmSync( path.join( MU, FIXTURE ), { force: true } );
	process.exit( 1 );
} );
