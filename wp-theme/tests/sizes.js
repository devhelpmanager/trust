/**
 * Адаптивность на 17 размерах экрана (шаг 7.1; ТЗ, раздел 18.1, п. 2) по всем страницам и типам
 * записей: все опубликованные страницы, главная, по одной записи каждого типа (статья, ответ, кейс,
 * сотрудник), блог, рубрика, тег, автор, поиск, 404 и скрытые «Проверка оформления» / «Все блоки»
 * (все блоки темы в тексте — открываются под администратором).
 *
 * На каждом размере и странице:
 * - нет прокрутки вбок и элементов за краем экрана (с учётом обрезки родителями: слайды карусели
 *   за краем ленты и целиком спрятанное за край — ловушка для ботов — не считаются);
 * - нет обрезанного текста: текст не вылезает из своего блока, который его обрезает (многоточие,
 *   «N строк» и полосы с прокруткой — задуманы, не считаются);
 * - на ширинах меньше 1024 px зоны нажатия: кнопки и ссылки с текстом — не ниже 44 px (и не уже 24 px,
 *   WCAG 2.5.8), значки — 44 × 44 px; зона считается с ::before / ::after и подписью поля; ссылки
 *   внутри строки текста — исключение WCAG;
 * - текст не мельче 12 px, поля ввода — не мельче 16 px;
 * - картинки не растянуты (пропорции как у файла, если не задан object-fit);
 * - нет ошибок в консоли.
 * Сетки с одинокой карточкой в последнем ряду печатаются списком — сверить с макетами.
 *
 * Телефоны и планшеты открываются как устройства с касанием (isMobile, hasTouch), 1280 и 1440 — как
 * компьютер. Одинаковые нарушения собираются вместе: элемент → страницы и размеры.
 *
 * Запуск: node wp-theme/tests/sizes.js [часть адреса …] (стенд с демо-контентом).
 *
 * @package Trust
 */

const { launch, URL, check, finish, clearLog, checkLog, collectConsoleErrors, login, wp } = require( './lib' );

const SIZES = [ [ 280, 653 ], [ 320, 568 ], [ 360, 740 ], [ 375, 667 ], [ 390, 844 ], [ 412, 915 ], [ 430, 932 ], [ 600, 960 ], [ 768, 1024 ], [ 820, 1180 ], [ 1024, 1366 ], [ 667, 375 ], [ 844, 390 ], [ 932, 430 ], [ 1024, 768 ], [ 1280, 800 ], [ 1440, 900 ] ];
const DESKTOP = [ 1280, 1440 ];

/**
 * Проверки страницы в браузере.
 *
 * @param {{touch: boolean}} args Нужна ли проверка зон нажатия.
 */
function audit( { touch } ) {
	const vw = document.documentElement.clientWidth;
	const out = { scroll: document.documentElement.scrollWidth - vw, edge: [], clipped: [], tap: [], small: [], input: [], stretched: [], orphans: [] };
	const block = ( el ) => {
		const host = el.closest( '[class*="b-"], section, header, footer, nav, aside, form' );
		const cls = host ? [ ...host.classList ].find( ( c ) => /^(b-|site-|hero|post|case|answer|doc|tag|author|search|nf|blog|rubric)/.test( c ) ) : '';
		return cls || ( host ? host.tagName.toLowerCase() : '' );
	};
	const sig = ( el ) => {
		const own = [ ...el.classList ].filter( ( c ) => ! /^(is-|has-|wp-image-|wp-elements-)/.test( c ) ).slice( 0, 2 ).join( '.' );
		return `${ block( el ) } › ${ el.tagName.toLowerCase() }${ own ? `.${ own }` : '' }`;
	};
	// Стили и прямоугольники — один раз на элемент (страница во время проверки не меняется).
	const styles = new Map();
	const rects = new Map();
	const C = ( el ) => styles.get( el ) || styles.set( el, getComputedStyle( el ) ).get( el );
	const R = ( el ) => rects.get( el ) || rects.set( el, el.getBoundingClientRect() ).get( el );
	const shown = ( el ) => el.checkVisibility( { checkOpacity: true, checkVisibilityCSS: true } );
	const clips = ( cs, axis ) => /hidden|clip/.test( 'x' === axis ? cs.overflowX : cs.overflowY );
	const scrolls = ( cs, axis ) => /auto|scroll/.test( 'x' === axis ? cs.overflowX : cs.overflowY );
	const srOnly = ( el ) => {
		const cs = C( el );
		const r = R( el );
		return r.width <= 2 || r.height <= 2 || 'auto' !== cs.clip || ( 'none' !== cs.clipPath && /inset\(50%/.test( cs.clipPath ) );
	};
	// Область, которую родители (overflow не visible) оставляют видимой потомкам элемента.
	const FULL = { left: -Infinity, right: Infinity, top: -Infinity, bottom: Infinity };
	const clipMemo = new Map();
	const clipFor = ( p ) => {
		if ( ! p || p === document.body || p === document.documentElement ) {
			return FULL;
		}
		if ( clipMemo.has( p ) ) {
			return clipMemo.get( p );
		}
		const cs = C( p );
		let c = 'fixed' === cs.position ? FULL : clipFor( p.parentElement );
		const x = clips( cs, 'x' ) || scrolls( cs, 'x' );
		const y = clips( cs, 'y' ) || scrolls( cs, 'y' );
		if ( x || y ) {
			const r = R( p );
			c = {
				left: x ? Math.max( c.left, r.left ) : c.left,
				right: x ? Math.min( c.right, r.right ) : c.right,
				top: y ? Math.max( c.top, r.top ) : c.top,
				bottom: y ? Math.min( c.bottom, r.bottom ) : c.bottom,
			};
		}
		clipMemo.set( p, c );
		return c;
	};
	const visibleRect = ( el ) => {
		const rect = R( el );
		const c = 'fixed' === C( el ).position ? FULL : clipFor( el.parentElement );
		const r = { left: Math.max( rect.left, c.left ), right: Math.min( rect.right, c.right ), top: Math.max( rect.top, c.top ), bottom: Math.min( rect.bottom, c.bottom ) };
		return r.right - r.left > 0 && r.bottom - r.top > 0 ? r : null;
	};
	// Ближайший родитель (или сам элемент), который обрезает содержимое.
	const clipperMemo = new Map();
	const clipper = ( el ) => {
		if ( ! el || el === document.body ) {
			return null;
		}
		if ( ! clipperMemo.has( el ) ) {
			const cs = C( el );
			clipperMemo.set( el, clips( cs, 'x' ) || clips( cs, 'y' ) || scrolls( cs, 'x' ) || scrolls( cs, 'y' ) ? el : clipper( el.parentElement ) );
		}
		return clipperMemo.get( el );
	};

	const all = [ ...document.body.querySelectorAll( '*' ) ].filter( ( el ) => ! el.closest( '#wpadminbar, script, style, noscript, template, svg' ) || 'svg' === el.tagName.toLowerCase() );
	const visible = all.filter( shown );
	const visibleSet = new Set( visible );

	// За краем экрана: видимая часть элемента выходит за ширину окна.
	const edge = new Set();
	visible.forEach( ( el ) => {
		const rect = R( el );
		if ( rect.width <= 0 || rect.height <= 0 || srOnly( el ) ) {
			return;
		}
		const r = visibleRect( el );
		// Целиком за краем (ловушка для ботов, спрятанные подписи) — приём скрытия, а не вылезший элемент.
		if ( ! r || r.left >= vw || r.right <= 0 ) {
			return;
		}
		if ( ( r.right > vw + 1 || r.left < -1 ) && ! edge.has( el.parentElement ) ) {
			edge.add( el );
			out.edge.push( [ sig( el ), `${ Math.round( r.left ) }…${ Math.round( r.right ) } при ширине ${ vw }` ] );
		}
	} );

	// Текст: размер шрифта и обрезка.
	const walker = document.createTreeWalker( document.body, NodeFilter.SHOW_TEXT );
	const range = document.createRange();
	for ( let node = walker.nextNode(); node; node = walker.nextNode() ) {
		const el = node.parentElement;
		if ( ! el || ! visibleSet.has( el ) || ! node.textContent.trim() || el.closest( 'svg' ) || srOnly( el ) ) {
			continue;
		}
		const cs = C( el );
		if ( parseFloat( cs.fontSize ) < 11.5 ) {
			out.small.push( [ sig( el ), `${ cs.fontSize } «${ node.textContent.trim().slice( 0, 30 ) }»` ] );
		}
		// Обрезка: ближайший родитель A с overflow hidden/clip режет текст, а элемент на пути внутри A —
		// целиком (если за краем A весь элемент — это слайд или свёрнутая панель, а не обрезанный текст).
		const a = clipper( el );
		if ( ! a ) {
			continue;
		}
		const acs = C( a );
		// Внутри полосы с прокруткой текст не обрезан — до него можно докрутить.
		if ( scrolls( acs, 'x' ) || scrolls( acs, 'y' ) || 'ellipsis' === acs.textOverflow || 'none' !== acs.webkitLineClamp || 'ellipsis' === cs.textOverflow || 'none' !== cs.webkitLineClamp ) {
			continue;
		}
		range.selectNodeContents( node );
		const tr = range.getBoundingClientRect();
		if ( tr.width <= 0 || tr.height <= 0 ) {
			continue;
		}
		const ar = R( a );
		const x = clips( acs, 'x' );
		const y = clips( acs, 'y' );
		const cut = ( x && ( tr.left < ar.left - 1 || tr.right > ar.right + 1 ) ) || ( y && ( tr.top < ar.top - 1 || tr.bottom > ar.bottom + 1 ) );
		const inside = tr.right > ar.left && tr.left < ar.right && tr.bottom > ar.top && tr.top < ar.bottom;
		if ( ! cut || ! inside ) {
			continue;
		}
		let child = el;
		while ( child !== a && child.parentElement !== a ) {
			child = child.parentElement;
		}
		const cr = child === a ? tr : R( child );
		if ( child === a || ( cr.left >= ar.left - 1 && cr.right <= ar.right + 1 && cr.top >= ar.top - 1 && cr.bottom <= ar.bottom + 1 ) ) {
			out.clipped.push( [ sig( el ), `«${ node.textContent.trim().slice( 0, 30 ) }» режет ${ sig( a ) }` ] );
		}
	}

	// Зоны нажатия (касание, ширина < 1024).
	if ( touch ) {
		const targets = document.querySelectorAll( 'a[href], button, input:not([type=hidden]), select, textarea, summary, [role="button"], [role="tab"]' );
		// Зона нажатия с учётом ::before / ::after с position: absolute и отрицательными отступами.
		// «Растянутая» ссылка (::after на всю карточку) — зона нажатия вся карточка: ближайший родитель с position.
		const zone = ( el ) => {
			const r = R( el );
			let w = r.width;
			let h = r.height;
			for ( const pseudo of [ '::before', '::after' ] ) {
				const ps = getComputedStyle( el, pseudo );
				if ( 'none' === ps.content || 'absolute' !== ps.position ) {
					continue;
				}
				let box = el;
				while ( box.parentElement && 'static' === C( box ).position ) {
					box = box.parentElement;
				}
				const br = R( box );
				const px = ( v ) => ( /px$/.test( v ) ? parseFloat( v ) : null );
				const [ t, rt, b, l ] = [ ps.top, ps.right, ps.bottom, ps.left ].map( px );
				if ( null !== l && null !== rt ) {
					w = Math.max( w, br.width - l - rt );
				}
				if ( null !== t && null !== b ) {
					h = Math.max( h, br.height - t - b );
				}
			}
			return { w, h };
		};
		targets.forEach( ( el ) => {
			let target = el;
			if ( el.matches( 'input, select, textarea' ) ) {
				// Подпись поля — тоже зона нажатия: по ней фокус переходит в поле.
				const label = el.closest( 'label' ) || ( el.id && document.querySelector( `label[for="${ el.id }"]` ) );
				if ( label && visibleSet.has( label ) && ( R( label ).height > R( el ).height || el.matches( '[type=checkbox], [type=radio]' ) ) ) {
					target = label;
				}
			}
			if ( ! visibleSet.has( target ) || ( target === el && srOnly( el ) ) ) {
				return;
			}
			// Нажать нельзя: неактивное превью (inert) или элемент без нажатий (pointer-events: none).
			if ( el.closest( '[inert]' ) || 'none' === C( el ).pointerEvents ) {
				return;
			}
			// Ссылка внутри строки текста (рядом есть текст того же абзаца) — исключение WCAG.
			if ( 'A' === el.tagName && 'inline' === C( el ).display ) {
				const text = [ ...el.parentElement.childNodes ].some( ( n ) => n !== el && ( 3 === n.nodeType || ( 1 === n.nodeType && 'inline' === C( n ).display ) ) && n.textContent.trim() );
				if ( text ) {
					return;
				}
			}
			// С текстом — высота не меньше 44 px (ширина — не меньше 24 px, WCAG 2.5.8); значок — 44 × 44.
			const z = zone( target );
			const hasText = '' !== ( target.innerText || '' ).trim();
			if ( z.h < 43.5 || z.w < ( hasText ? 24 : 43.5 ) ) {
				out.tap.push( [ sig( target ), `${ Math.round( z.w ) }×${ Math.round( z.h ) }` ] );
			}
		} );
	}

	// Поля ввода не мельче 16 px (иначе iOS увеличивает страницу при вводе).
	document.querySelectorAll( 'input:not([type=hidden]):not([type=checkbox]):not([type=radio]):not([type=submit]):not([type=button]):not([type=range]), textarea, select' ).forEach( ( el ) => {
		if ( visibleSet.has( el ) && parseFloat( C( el ).fontSize ) < 15.5 ) {
			out.input.push( [ sig( el ), C( el ).fontSize ] );
		}
	} );

	// Растянутые картинки: пропорции блока и файла (или width/height в разметке) расходятся > 2 %.
	document.querySelectorAll( 'img' ).forEach( ( img ) => {
		if ( ! visibleSet.has( img ) || 'fill' !== C( img ).objectFit ) {
			return;
		}
		// Пропорции файла: загруженного — по нему (у <picture> — выбранного источника), ещё не
		// загруженного — по aspect-ratio из width/height выбранного <source> или самой картинки.
		const ratio = C( img ).aspectRatio.match( /([\d.]+)\s*\/\s*([\d.]+)/ );
		const nw = img.naturalWidth || ( ratio ? +ratio[ 1 ] : +img.getAttribute( 'width' ) );
		const nh = img.naturalHeight || ( ratio ? +ratio[ 2 ] : +img.getAttribute( 'height' ) );
		const r = R( img );
		if ( ! nw || ! nh || r.width < 4 || r.height < 4 ) {
			return;
		}
		const diff = Math.abs( ( r.width / r.height ) / ( nw / nh ) - 1 );
		if ( diff > 0.02 ) {
			out.stretched.push( [ sig( img ), `${ Math.round( r.width ) }×${ Math.round( r.height ) } при ${ nw }×${ nh }` ] );
		}
	} );

	// Сетки с одной карточкой в последнем ряду.
	visible.forEach( ( el ) => {
		const cs = C( el );
		if ( ! /grid/.test( cs.display ) ) {
			return;
		}
		const cols = cs.gridTemplateColumns.split( ' ' ).filter( Boolean ).length;
		const items = [ ...el.children ].filter( ( c ) => visibleSet.has( c ) && 'absolute' !== C( c ).position );
		if ( cols < 2 || items.length <= cols ) {
			return;
		}
		const rows = new Map();
		items.forEach( ( c ) => {
			const top = Math.round( R( c ).top );
			rows.set( top, ( rows.get( top ) || 0 ) + 1 );
		} );
		const last = [ ...rows.entries() ].sort( ( a, b ) => a[ 0 ] - b[ 0 ] ).pop();
		if ( rows.size > 1 && 1 === last[ 1 ] && R( items[ items.length - 1 ] ).width < R( el ).width * 0.75 ) {
			out.orphans.push( [ sig( el ), `${ items.length } карточек, ${ cols } колонки` ] );
		}
	} );
	return out;
}

( async () => {
	clearLog();
	const filter = process.argv.slice( 2 );
	const list = JSON.parse( wp( 'eval', `
		$one = static fn( $type ) => get_permalink( get_posts( array( 'post_type' => $type, 'post_status' => 'publish', 'numberposts' => 1, 'orderby' => 'date', 'order' => 'DESC' ) )[0] ?? 0 );
		$public = array_map( 'get_permalink', get_pages( array( 'post_status' => 'publish' ) ) );
		// Статья из макета — с содержанием, комментариями и «Читайте также».
		$public[] = get_permalink( get_posts( array( 'post_type' => 'post', 'post_status' => 'publish', 'numberposts' => 1, 'orderby' => 'comment_count', 'order' => 'DESC' ) )[0] ?? 0 );
		$public[] = $one( 'question' );
		$public[] = $one( 'case' );
		$public[] = $one( 'team' );
		$cat = get_terms( array( 'taxonomy' => 'category', 'orderby' => 'count', 'order' => 'DESC', 'number' => 1 ) )[0];
		$tag = get_terms( array( 'taxonomy' => 'post_tag', 'orderby' => 'count', 'order' => 'DESC', 'number' => 1 ) )[0];
		$public[] = get_term_link( $cat );
		$public[] = get_term_link( $tag );
		$author = get_users( array( 'has_published_posts' => array( 'post' ), 'number' => 1 ) )[0];
		$public[] = get_author_posts_url( $author->ID );
		$public[] = home_url( '/?s=seo' );
		$public[] = home_url( '/net-takoy-stranicy-7-1/' );
		$hidden = array();
		foreach ( array( 'post' => 'vse-bloki', 'question' => 'proverka-oformleniya', 'case' => 'proverka-oformleniya', 'page' => 'proverka-oformleniya-dokument' ) as $type => $slug ) {
			$p = get_posts( array( 'post_type' => $type, 'name' => $slug, 'post_status' => 'private', 'numberposts' => 1 ) )[0] ?? null;
			if ( $p ) {
				// Адрес как у опубликованной (у личной записи WP-CLI отдаёт ?p=ID).
				$p->post_status = 'publish';
				$hidden[] = get_permalink( $p );
			}
		}
		$page = get_page_by_path( 'proverka-oformleniya' );
		if ( $page ) {
			$page->post_status = 'publish';
			$hidden[] = get_permalink( $page );
		}
		echo wp_json_encode( array( 'public' => array_values( array_unique( array_filter( $public ) ) ), 'hidden' => $hidden ) );
	` ) );
	const pick = ( urls ) => urls.filter( ( u ) => ! filter.length || filter.some( ( f ) => u.includes( f ) ) );
	const urls = [ ...pick( list.public ).map( ( u ) => [ u, false ] ), ...pick( list.hidden ).map( ( u ) => [ u, true ] ) ];
	check( `Страницы для проверки: ${ urls.length } (из них скрытых — ${ urls.filter( ( u ) => u[ 1 ] ).length })`, urls.length >= ( filter.length ? 1 : 40 ) );

	// Администратор — без верхней панели: она не часть темы.
	let bar = '';
	try {
		bar = wp( 'user', 'meta', 'get', 'admin', 'show_admin_bar_front' ).trim();
	} catch ( e ) {}
	wp( 'user', 'meta', 'update', 'admin', 'show_admin_bar_front', 'false' );

	const browser = await launch();
	const groups = { scroll: new Map(), edge: new Map(), clipped: new Map(), tap: new Map(), small: new Map(), input: new Map(), stretched: new Map(), orphans: new Map(), console: new Map() };
	const add = ( kind, key, where, detail ) => {
		const g = groups[ kind ].get( key ) || { where: new Set(), sizes: new Set(), detail };
		g.where.add( where[ 0 ] );
		g.sizes.add( where[ 1 ] );
		groups[ kind ].set( key, g );
	};
	try {
		for ( const [ w, h ] of SIZES ) {
			const desktop = DESKTOP.includes( w );
			const size = `${ w }×${ h }`;
			const opts = { viewport: { width: w, height: h }, isMobile: ! desktop, hasTouch: ! desktop };
			const pub = await browser.newContext( opts );
			const adm = await browser.newContext( opts );
			const pages = { false: await pub.newPage(), true: await adm.newPage() };
			const errors = { false: collectConsoleErrors( pages.false ), true: collectConsoleErrors( pages.true ) };
			if ( urls.some( ( u ) => u[ 1 ] ) ) {
				await login( pages.true );
			}
			for ( const page of Object.values( pages ) ) {
				await page.route( ( u ) => ! u.href.startsWith( URL ), ( route ) => route.fulfill( { status: 200, body: '' } ) );
			}
			for ( const [ url, hidden ] of urls ) {
				const page = pages[ hidden ];
				const before = errors[ hidden ].length;
				await page.goto( url, { waitUntil: 'load' } );
				await page.waitForLoadState( 'networkidle' ).catch( () => {} );
				await page.waitForTimeout( 100 );
				const short = url.replace( URL, '' ) || '/';
				const r = await page.evaluate( audit, { touch: w < 1024 } );
				// Одинокие карточки — только на настоящих страницах (в «Все блоки» блоки стоят в узкой колонке текста).
				if ( hidden ) {
					r.orphans = [];
				}
				const where = [ short, size ];
				if ( r.scroll > 1 ) {
					add( 'scroll', short, where, `${ r.scroll } px` );
				}
				for ( const kind of [ 'edge', 'clipped', 'tap', 'small', 'input', 'stretched', 'orphans' ] ) {
					r[ kind ].forEach( ( [ key, detail ] ) => add( kind, key, where, detail ) );
				}
				const fresh = errors[ hidden ].slice( before ).filter( ( e ) => ! url.includes( 'net-takoy' ) || ! /status of 404/.test( e ) );
				fresh.forEach( ( e ) => add( 'console', e.replace( /^\S+: /, '' ).slice( 0, 120 ), where, '' ) );
			}
			await pub.close();
			await adm.close();
			process.stdout.write( `  ${ size } ✓\n` );
		}
	} finally {
		await browser.close();
		if ( bar ) {
			wp( 'user', 'meta', 'update', 'admin', 'show_admin_bar_front', bar );
		} else {
			wp( 'user', 'meta', 'delete', 'admin', 'show_admin_bar_front' );
		}
	}

	const show = ( kind ) => [ ...groups[ kind ].entries() ].map( ( [ key, g ] ) => `${ key } — ${ g.detail }; размеры: ${ [ ...g.sizes ].join( ', ' ) }; страницы (${ g.where.size }): ${ [ ...g.where ].slice( 0, 4 ).join( ' ' ) }` );
	const report = ( name, kind ) => {
		const lines = show( kind );
		check( name, 0 === lines.length, lines.length ? `\n      ${ lines.slice( 0, 25 ).join( '\n      ' ) }` : '' );
	};
	report( 'Нет прокрутки вбок', 'scroll' );
	report( 'Нет элементов за краем экрана', 'edge' );
	report( 'Нет обрезанного текста', 'clipped' );
	report( 'Зоны нажатия ≥ 44 px на ширинах < 1024', 'tap' );
	report( 'Текст не мельче 12 px', 'small' );
	report( 'Поля ввода не мельче 16 px', 'input' );
	report( 'Картинки не растянуты', 'stretched' );
	report( 'Консоль браузера без ошибок', 'console' );
	const orphans = show( 'orphans' );
	console.log( `  Сетки с одной карточкой в последнем ряду (сверить с макетами): ${ orphans.length ? `\n      ${ orphans.join( '\n      ' ) }` : '—' }` );
	checkLog();
	finish();
} )().catch( ( e ) => {
	console.error( e );
	process.exit( 1 );
} );
