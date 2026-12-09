/**
 * Блок «Главная диаграмма» (шаг 4.19, макет bloki-uslug/1.1-diagramma-oval.html): лента карточек
 * работ по кругу — после последней снова первая, слева от первой — последняя.
 *
 * Листается стрелками, точками, клавишами ← → (фокус на стрелке или точке), свайпом, перетаскиванием
 * мышью, жестом тачпада вбок, нажатием на соседнюю карточку или на долю овала. Активная работа:
 * карточка по центру в цвете своей доли, доля на овале поднята, в центре овала — её процент.
 *
 * Лента (render.php): копии карточек, настоящие карточки, копии. По центру — карточка с номером
 * --i в ленте. Ушли на копию — после анимации лента без анимации встаёт на ту же работу среди
 * настоящих карточек (визуально ничего не меняется).
 */
( () => {
	const START = 8; // Сдвиг, после которого жест считается перетаскиванием, а не нажатием.

	function init( root ) {
		const track = root.querySelector( '[data-diagram-track]' );
		const viewport = root.querySelector( '[data-diagram-viewport]' );
		const n = Number( root.dataset.count ) || 0;
		if ( ! track || ! viewport || n < 2 ) {
			return;
		}
		const cards = Array.from( track.querySelectorAll( '[data-diagram-card]' ) );
		if ( cards.length !== 3 * n ) {
			return;
		}
		const segs = root.querySelectorAll( '[data-diagram-seg]' );
		const labels = root.querySelectorAll( '[data-diagram-label]' );
		const dots = Array.from( root.querySelectorAll( '[data-diagram-dot]' ) );
		const center = root.querySelector( '[data-diagram-center]' );
		const big = root.querySelector( '[data-diagram-big]' );
		const cname = root.querySelector( '[data-diagram-cname]' );
		const prev = root.querySelector( '[data-diagram-prev]' );
		const next = root.querySelector( '[data-diagram-next]' );
		const mod = ( k ) => ( ( k % n ) + n ) % n;

		let pos = n; // Карточка ленты по центру: первая настоящая.

		// Ширина карточки с промежутком.
		function step() {
			const gap = parseFloat( getComputedStyle( track ).columnGap ) || 0;
			return cards[ pos ].offsetWidth + gap;
		}

		function animated() {
			return parseFloat( getComputedStyle( track ).transitionDuration ) > 0;
		}

		function paint() {
			const work = mod( pos );
			cards.forEach( ( card, k ) => {
				const on = k === pos;
				card.classList.toggle( 'is-active', on );
				card.classList.remove( 'is-hover' );
				// Соседние карточки — превью (inert): недоступны с клавиатуры и скрыты от скринридеров.
				// Нажатия по ним получает лента — какую выбрали, считает offset() по координатам.
				card.inert = ! on;
			} );
			segs.forEach( ( seg ) => seg.classList.toggle( 'is-active', Number( seg.dataset.diagramSeg ) === work ) );
			labels.forEach( ( label ) => label.classList.toggle( 'is-active', Number( label.dataset.diagramLabel ) === work ) );
			dots.forEach( ( dot ) => {
				const on = Number( dot.dataset.diagramDot ) === work;
				dot.classList.toggle( 'is-active', on );
				dot.setAttribute( 'aria-current', on ? 'true' : 'false' );
			} );
			const real = cards[ n + work ];
			if ( center ) {
				for ( let c = 1; c <= n; c++ ) {
					center.classList.toggle( `is-c${ c }`, c === work + 1 );
				}
			}
			if ( big ) {
				big.textContent = `${ real.dataset.pct }%`;
			}
			if ( cname ) {
				const name = real.querySelector( '.b-diagram__name' );
				cname.textContent = name ? name.textContent : '';
			}
		}

		// По центру копия — встать на ту же работу среди настоящих карточек, без анимации.
		function settle() {
			if ( pos >= n && pos < 2 * n ) {
				return;
			}
			pos = n + mod( pos );
			track.classList.add( 'no-anim' );
			track.style.setProperty( '--i', String( pos ) );
			paint();
			void track.offsetWidth; // Применить сдвиг до возврата анимации.
			track.classList.remove( 'no-anim' );
		}

		function move( delta ) {
			if ( ! delta ) {
				track.style.setProperty( '--drag', '0px' );
				return;
			}
			if ( pos + delta < 1 || pos + delta > 3 * n - 2 ) {
				settle(); // Частые нажатия: лента не должна уйти за копии.
			}
			pos += delta;
			track.style.setProperty( '--i', String( pos ) );
			track.style.setProperty( '--drag', '0px' );
			paint();
			if ( ! animated() ) {
				settle();
			}
		}

		// К работе — коротким путём по кругу.
		function goWork( work ) {
			let delta = mod( work - mod( pos ) );
			if ( delta > n / 2 ) {
				delta -= n;
			}
			move( delta );
		}

		track.addEventListener( 'transitionend', ( event ) => {
			if ( event.target === track && 'transform' === event.propertyName ) {
				settle();
			}
		} );

		if ( prev ) {
			prev.addEventListener( 'click', () => move( -1 ) );
		}
		if ( next ) {
			next.addEventListener( 'click', () => move( 1 ) );
		}
		dots.forEach( ( dot ) => dot.addEventListener( 'click', () => goWork( Number( dot.dataset.diagramDot ) ) ) );
		segs.forEach( ( seg ) => seg.addEventListener( 'click', () => goWork( Number( seg.dataset.diagramSeg ) ) ) );

		[ prev, next, ...dots ].filter( Boolean ).forEach( ( button ) =>
			button.addEventListener( 'keydown', ( event ) => {
				if ( 'ArrowLeft' === event.key || 'ArrowRight' === event.key ) {
					event.preventDefault();
					move( 'ArrowLeft' === event.key ? -1 : 1 );
				}
			} )
		);

		// Перетаскивание. Вертикальная прокрутка страницы пальцем остаётся браузеру (touch-action: pan-y).
		let drag = null;
		let dragged = false;

		function finish( event ) {
			if ( ! drag ) {
				return;
			}
			const active = drag.active;
			const dx = active && event ? Math.max( -drag.limit, Math.min( drag.limit, event.clientX - drag.x ) ) : 0;
			const threshold = Math.min( 80, drag.step * 0.15 );
			drag = null;
			viewport.classList.remove( 'is-dragging' );
			track.classList.remove( 'no-anim' );
			if ( ! active ) {
				return;
			}
			dragged = true; // Нажатие после перетаскивания не считается (см. click ниже).
			window.setTimeout( () => ( dragged = false ), 0 );
			if ( dx <= -threshold ) {
				move( 1 );
			} else if ( dx >= threshold ) {
				move( -1 );
			} else {
				move( 0 );
			}
		}

		viewport.addEventListener( 'pointerdown', ( event ) => {
			if ( ( 'mouse' === event.pointerType && 0 !== event.button ) || ! event.isPrimary ) {
				return;
			}
			drag = { x: event.clientX, y: event.clientY, id: event.pointerId, active: false };
		} );

		viewport.addEventListener( 'pointermove', ( event ) => {
			if ( ! drag || event.pointerId !== drag.id ) {
				return;
			}
			const dx = event.clientX - drag.x;
			const dy = event.clientY - drag.y;
			if ( ! drag.active ) {
				if ( Math.abs( dx ) < START || Math.abs( dx ) < Math.abs( dy ) ) {
					if ( Math.abs( dy ) > START ) {
						drag = null; // Вертикальный жест — это прокрутка страницы.
					}
					return;
				}
				settle();
				drag.active = true;
				drag.x = event.clientX - Math.sign( dx ) * START;
				drag.step = step();
				drag.limit = drag.step * 1.1;
				viewport.classList.add( 'is-dragging' );
				track.classList.add( 'no-anim' );
				if ( 'mouse' === event.pointerType && viewport.setPointerCapture ) {
					try {
						viewport.setPointerCapture( event.pointerId );
					} catch ( e ) {}
				}
			}
			event.preventDefault();
			const shift = Math.max( -drag.limit, Math.min( drag.limit, event.clientX - drag.x ) );
			track.style.setProperty( '--drag', `${ shift }px` );
		} );

		viewport.addEventListener( 'pointerup', finish );
		viewport.addEventListener( 'pointercancel', () => finish( null ) );
		viewport.addEventListener( 'lostpointercapture', ( event ) => event.target === viewport && drag && drag.active && finish( null ) );

		// После перетаскивания не переходить по ссылке и не выбирать карточку.
		viewport.addEventListener(
			'click',
			( event ) => {
				if ( dragged ) {
					event.preventDefault();
					event.stopPropagation();
				}
			},
			true
		);
		viewport.addEventListener( 'dragstart', ( event ) => event.preventDefault() );

		// Сколько карточек от центральной до точки x (0 — сама центральная или промежуток рядом).
		function offset( x ) {
			const box = viewport.getBoundingClientRect();
			const width = cards[ pos ].offsetWidth;
			const shift = x - ( box.left + box.width / 2 );
			if ( Math.abs( shift ) <= width / 2 ) {
				return 0;
			}
			return Math.sign( shift ) * Math.round( ( Math.abs( shift ) - width / 2 ) / step() + 0.5 );
		}

		// Нажатие на соседнюю карточку — она встаёт в центр.
		viewport.addEventListener( 'click', ( event ) => {
			const delta = event.target.closest( '.b-diagram__card.is-active' ) ? 0 : offset( event.clientX );
			if ( delta ) {
				move( delta );
			}
		} );

		// Мышь над соседней карточкой — она подсвечивается и поднимается (как в макете).
		viewport.addEventListener( 'pointermove', ( event ) => {
			if ( 'mouse' !== event.pointerType || drag ) {
				return;
			}
			const delta = offset( event.clientX );
			cards.forEach( ( card, k ) => card.classList.toggle( 'is-hover', delta !== 0 && k === pos + delta ) );
			viewport.classList.toggle( 'is-pointing', 0 !== delta );
		} );
		viewport.addEventListener( 'pointerleave', () => {
			cards.forEach( ( card ) => card.classList.remove( 'is-hover' ) );
			viewport.classList.remove( 'is-pointing' );
		} );

		// Жест тачпада вбок: одна карточка за жест.
		let wheel = 0;
		let lock = 0;
		viewport.addEventListener(
			'wheel',
			( event ) => {
				const ax = Math.abs( event.deltaX );
				if ( ax <= Math.abs( event.deltaY ) || ax < 2 ) {
					return;
				}
				event.preventDefault(); // Не «Назад» в истории браузера по жесту.
				const now = Date.now();
				if ( now < lock ) {
					wheel = 0;
					return;
				}
				wheel += event.deltaX;
				if ( Math.abs( wheel ) > 40 ) {
					move( wheel > 0 ? 1 : -1 );
					wheel = 0;
					lock = now + 600;
				}
			},
			{ passive: false }
		);

		paint();
	}

	document.querySelectorAll( '[data-diagram]' ).forEach( init );
} )();
