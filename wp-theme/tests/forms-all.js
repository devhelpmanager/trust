/**
 * Все формы сайта (шаг 7.1; ТЗ, раздел 18.1, п. 4) — через REST trust/v1/forms/{тип}, по описаниям
 * форм из Trust\Forms::types() (новая форма попадает в проверку сама).
 *
 * У каждой формы:
 * - верные данные (все поля, согласия) — 200 и запись: заявка «Заявки» нужного типа (у вопроса и
 *   отзыва — ещё вопрос / отзыв на модерации, связанные с заявкой), у комментария — комментарий;
 * - уходит письмо (перехватчик почты fixtures/trust-test-notify.php);
 * - пустые обязательные поля — 400 с ошибкой у каждого из них, запись не создана;
 * - без галочки согласия — 400, ошибка у согласия;
 * - заполнена ловушка для ботов — «успешно», но ничего не сохранено и письма нет;
 * - лимит частоты: после 8 отправок с одного адреса — 429.
 * Проверки в браузере (вид, ошибки у полей, экран «Отправлено») — в тестах блоков с формами.
 *
 * На время теста: капча выключена, получатели писем — по умолчанию (администратор). В конце
 * созданные записи, журнал писем и настройки возвращаются как были.
 *
 * Запуск: node wp-theme/tests/forms-all.js (стенд с демо-контентом).
 *
 * @package Trust
 */

const fs = require( 'fs' );
const path = require( 'path' );
const { URL, DEV_DIR, check, finish, wp, clearLog, checkLog, getSettings, setSettings, resetFormLimits, formToken, postForm } = require( './lib' );

const MU = path.join( DEV_DIR, 'wordpress/wp-content/mu-plugins' );
const FIXTURE = 'trust-test-notify.php';
const SETTINGS = [ 'forms_captcha' ];
const MARK = 'Проверка форм 7.1';
const sleep = ( ms ) => new Promise( ( r ) => setTimeout( r, ms ) );
const php = ( code ) => JSON.parse( wp( 'eval', code ) || 'null' );
const mails = () => php( "echo wp_json_encode( get_option( 'trust_test_mails', array() ) );" ) || [];
const leads = () => php( "echo wp_json_encode( array_map( 'intval', get_posts( array( 'post_type' => 'lead', 'post_status' => 'any', 'numberposts' => -1, 'fields' => 'ids' ) ) ) );" );

/** Верное значение поля по его описанию. */
function value( name, field ) {
	const options = Object.keys( field.options || {} );
	switch ( field.type ) {
		case 'email':
			return 'forms-test@example.com';
		case 'url':
			return 'https://example.com';
		case 'tel':
			return '+7 900 000-00-00';
		case 'contact':
			return 'forms-test@example.com';
		case 'choice':
			return options[ 0 ];
		case 'checkbox':
			return '1';
		case 'textarea':
			return `${ MARK }: достаточно длинный текст, чтобы пройти все правила длины поля.`;
		default:
			return /contact/.test( name ) ? '+7 900 000-00-00' : MARK.slice( 0, Math.max( field.min || 0, Math.min( field.max || 100, MARK.length ) ) );
	}
}

/** Ждёт, пока писем станет больше, чем было (уведомления уходят в конце запроса). */
async function waitMails( count ) {
	for ( let i = 0; i < 20; i++ ) {
		const list = mails();
		if ( list.length > count ) {
			return list;
		}
		await sleep( 250 );
	}
	return mails();
}

( async () => {
	clearLog();
	resetFormLimits();
	const saved = getSettings( SETTINGS );
	const leadsBefore = new Set( leads() );
	const types = php( `echo wp_json_encode( array_map( static fn( $t ) => array( 'lead' => $t['lead'] ?? true, 'fields' => $t['fields'], 'consents' => array_keys( $t['consents'] ?? array() ) ), Trust\\Forms::types() ) );` );
	const post = php( "echo (int) ( get_posts( array( 'post_type' => 'post', 'post_status' => 'publish', 'numberposts' => 1, 'orderby' => 'comment_count', 'order' => 'DESC' ) )[0]->ID ?? 0 );" );
	fs.copyFileSync( path.join( __dirname, 'fixtures', FIXTURE ), path.join( MU, FIXTURE ) );
	const created = { comments: [] };

	try {
		setSettings( { forms_captcha: 'none' } );
		wp( 'option', 'delete', 'trust_test_mails' );
		const names = Object.keys( types );
		check( `Формы сайта: ${ names.join( ', ' ) }`, names.length >= 11 && [ 'callback', 'comment', 'question', 'audit', 'brief', 'brief-quick', 'calculator', 'leader', 'review', 'resume', 'contact' ].every( ( n ) => names.includes( n ) ) );

		const t = await formToken();
		await sleep( 3100 );
		const hidden = { _trust_token: t.token, _trust_nonce: t.nonce, page: `${ URL }/kontakty/` };

		for ( const [ type, form ] of Object.entries( types ) ) {
			resetFormLimits();
			const fields = {};
			for ( const [ name, field ] of Object.entries( form.fields ) ) {
				fields[ 'choices' === field.type ? `${ name }[]` : name ] = 'choices' === field.type ? 'Свой вариант' : value( name, field );
			}
			const consents = Object.fromEntries( form.consents.map( ( c ) => [ c, '1' ] ) );
			const extra = 'comment' === type ? { comment_post_ID: String( post ) } : {};
			const valid = { ...hidden, ...extra, ...fields, ...consents };

			// Верные данные: запись и письмо.
			const mailCount = mails().length;
			const r = await postForm( type, valid );
			const sent = await waitMails( mailCount );
			let record = false;
			let detail = `${ r.status } ${ r.text.slice( 0, 160 ) }`;
			if ( form.lead ) {
				const lead = r.body?.lead || 0;
				const info = lead ? php( `$p = get_post( ${ lead } ); echo wp_json_encode( array( 'type' => $p ? $p->post_type : '', 'form' => get_post_meta( ${ lead }, 'trust_form', true ), 'related' => (int) get_post_meta( ${ lead }, 'trust_related', true ) ) );` ) : {};
				record = 'lead' === info.type && type === info.form;
				detail += ` → ${ JSON.stringify( info ) }`;
				if ( [ 'question', 'review' ].includes( type ) ) {
					const rel = info.related ? php( `$p = get_post( ${ info.related } ); echo wp_json_encode( array( 'type' => $p->post_type, 'status' => $p->post_status ) );` ) : {};
					record = record && rel.type === type && 'pending' === rel.status;
					detail += ` ${ JSON.stringify( rel ) }`;
					if ( info.related ) {
						wp( 'post', 'delete', String( info.related ), '--force', '--quiet' );
					}
				}
			} else {
				const id = r.body?.comment || r.body?.id || 0;
				record = !! id && !! php( `echo wp_json_encode( (bool) get_comment( ${ id } ) );` );
				if ( id ) {
					created.comments.push( id );
				}
			}
			check( `${ type }: верные данные — 200 и запись${ [ 'question', 'review' ].includes( type ) ? ` (заявка и ${ 'question' === type ? 'вопрос' : 'отзыв' } на модерации)` : '' }`, 200 === r.status && r.body?.ok && record, detail );
			check( `${ type }: уходит письмо`, sent.length > mailCount, sent.length > mailCount ? sent[ sent.length - 1 ].subject : 'писем нет' );

			// Пустые обязательные поля.
			const required = Object.entries( form.fields ).filter( ( [ , f ] ) => f.required ).map( ( [ n ] ) => n );
			const empty = { ...valid };
			required.forEach( ( n ) => ( empty[ n ] = '' ) );
			const before = leads().length;
			const e = await postForm( type, empty );
			const errs = Object.keys( e.body?.errors || {} );
			check( `${ type }: пустые обязательные поля (${ required.join( ', ' ) }) — 400, ошибка у каждого, без записи`, 400 === e.status && required.every( ( n ) => errs.includes( n ) ) && leads().length === before, `${ e.status } ${ errs.join( ', ' ) }` );

			// Без согласия.
			const noConsent = { ...valid };
			form.consents.forEach( ( c ) => ( noConsent[ c ] = '' ) );
			const c = await postForm( type, noConsent );
			check( `${ type }: без согласия — 400`, 400 === c.status && form.consents.every( ( n ) => Object.keys( c.body?.errors || {} ).includes( n ) ) && leads().length === before, `${ c.status } ${ c.text.slice( 0, 120 ) }` );

			// Ловушка.
			const mailBefore = mails().length;
			const h = await postForm( type, { ...valid, trust_website: 'http://spam.example' } );
			await sleep( 300 );
			check( `${ type }: ловушка — «успешно» без записи и письма`, 200 === h.status && h.body?.ok && ! h.body?.lead && leads().length === before && mails().length === mailBefore, h.text.slice( 0, 120 ) );
		}

		// Лимит частоты.
		resetFormLimits();
		const callback = { ...hidden, name: MARK, contact: 'forms-test@example.com', consent: '1' };
		const statuses = [];
		for ( let i = 0; i < 9; i++ ) {
			statuses.push( ( await postForm( 'callback', callback ) ).status );
		}
		check( 'Лимит частоты: 8 отправок проходят, 9-я — 429', statuses.slice( 0, 8 ).every( ( s ) => 200 === s ) && 429 === statuses[ 8 ], statuses.join( ' ' ) );
	} finally {
		const fresh = leads().filter( ( id ) => ! leadsBefore.has( id ) );
		if ( fresh.length ) {
			wp( 'post', 'delete', ...fresh.map( String ), '--force', '--quiet' );
		}
		// Вопросы и отзывы, созданные ловушкой или повторами, если остались.
		wp( 'eval', `foreach ( get_posts( array( 'post_type' => array( 'question', 'review' ), 'post_status' => 'any', 'numberposts' => -1, 's' => '${ MARK }' ) ) as $p ) { wp_delete_post( $p->ID, true ); }` );
		created.comments.forEach( ( id ) => wp( 'comment', 'delete', String( id ), '--force', '--quiet' ) );
		wp( 'option', 'delete', 'trust_test_mails' );
		fs.rmSync( path.join( MU, FIXTURE ), { force: true } );
		setSettings( saved );
		resetFormLimits();
	}
	checkLog();
	finish();
} )().catch( ( e ) => {
	console.error( e );
	process.exit( 1 );
} );
