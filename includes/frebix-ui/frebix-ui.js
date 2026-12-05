/* Frebix UI — replay a plugin mark's motion on hover. Source: ~/Frebix/lib/frebix-ui/ */
( function () {
	document.querySelectorAll( '.fxui-markbox' ).forEach( function ( box ) {
		var mark = box.querySelector( '.fxui-mark' );
		if ( ! mark ) {
			return;
		}
		var host = box.closest( '.fxui-plugin' ) || box;
		host.addEventListener( 'mouseenter', function () {
			mark.classList.remove( 'is-playing' );
			void mark.getBoundingClientRect(); // restart the animation
			mark.classList.add( 'is-playing' );
		} );
	} );
}() );

/* Tabs that do not fit: keep the current one in view and fade the edge that has more ----------------- */
( function () {
	document.querySelectorAll( '.fxui-tabs' ).forEach( function ( nav ) {
		var edges = function () {
			var more = nav.scrollWidth - nav.clientWidth;
			nav.classList.toggle( 'is-more-start', more > 1 && nav.scrollLeft > 1 );
			nav.classList.toggle( 'is-more-end', more > 1 && nav.scrollLeft < more - 1 );
		};
		var active = nav.querySelector( '.is-active' );
		if ( active ) {
			var a = active.getBoundingClientRect(), n = nav.getBoundingClientRect();
			if ( a.right > n.right ) {
				nav.scrollLeft += a.left - n.left - 48;
			}
		}
		edges();
		nav.addEventListener( 'scroll', edges, { passive: true } );
		window.addEventListener( 'resize', edges );
	} );
}() );

/* Components (1.1) ------------------------------------------------------------------------------------- */
( function () {
	// Save bar: forms marked data-fxui-form get "is-dirty" once something changes; leaving asks first.
	document.querySelectorAll( 'form[data-fxui-form]' ).forEach( function ( form ) {
		var dirty = function () { form.classList.add( 'is-dirty' ); };
		form.addEventListener( 'input', dirty );
		form.addEventListener( 'change', dirty );
		form.addEventListener( 'reset', function () {
			form.classList.remove( 'is-dirty' );
			setTimeout( function () { refreshWhen( form ); form.dispatchEvent( new CustomEvent( 'fxui:reset' ) ); } ); // Discard: re-check "shown when" rules
		} );
		form.addEventListener( 'submit', function () { form.classList.remove( 'is-dirty' ); form.dataset.fxuiSent = '1'; } );
	} );
	window.addEventListener( 'beforeunload', function ( e ) {
		if ( document.querySelector( 'form[data-fxui-form].is-dirty' ) ) {
			e.preventDefault();
			e.returnValue = '';
		}
	} );

	// "Shown when": <div data-fxui-when="type=category|role"> shows only while that field has one of the values.
	// Fields inside a hidden block are disabled, so they are not sent.
	function refreshWhen( scope ) {
		scope.querySelectorAll( '[data-fxui-when]' ).forEach( function ( el ) {
			var rule = el.getAttribute( 'data-fxui-when' ).split( '=' );
			var form = el.closest( 'form' ) || scope;
			var picked = form.querySelector( '[name="' + rule[0] + '"]:checked' ) || form.querySelector( 'select[name="' + rule[0] + '"], input[type="hidden"][name="' + rule[0] + '"]' );
			var on = !! picked && rule[1].split( '|' ).indexOf( picked.value ) > -1;
			el.hidden = ! on;
			el.querySelectorAll( 'input, select, textarea' ).forEach( function ( f ) {
				if ( on ) {
					if ( f.dataset.fxuiOff ) { f.disabled = false; delete f.dataset.fxuiOff; }
				} else if ( ! f.disabled ) {
					f.disabled = true; f.dataset.fxuiOff = '1';
				}
			} );
		} );
	}
	document.addEventListener( 'change', function ( e ) {
		if ( e.target.form ) { refreshWhen( e.target.form ); }
	} );
	document.querySelectorAll( 'form' ).forEach( refreshWhen );

	// Dialogs: data-fxui-open="<dialog id>" opens it; data-fxui-fill='{"name":"value"}' fills its form first.
	// Hidden inputs marked data-fxui-reset are emptied on every open (form.reset() does not touch them)
	// (a value "label|id" for a <select> adds that option when it is missing, e.g. a product search box).
	document.addEventListener( 'click', function ( e ) {
		var opener = e.target.closest( '[data-fxui-open]' );
		if ( opener ) {
			var dlg = document.getElementById( opener.getAttribute( 'data-fxui-open' ) );
			if ( ! dlg || ! dlg.showModal ) { return; }
			e.preventDefault();
			var form = dlg.querySelector( 'form' );
			if ( form ) {
				form.reset();
				// reset() leaves hidden inputs and added <option>s alone: clear what a previous edit left behind.
				form.querySelectorAll( '[data-fxui-reset]' ).forEach( function ( f ) { f.value = ''; } );
				form.querySelectorAll( 'option[data-fxui-added]' ).forEach( function ( o ) { o.remove(); } );
				form.querySelectorAll( 'select' ).forEach( function ( f ) { if ( window.jQuery ) { window.jQuery( f ).trigger( 'change.select2' ); } } );
				var fill = {};
				try { fill = JSON.parse( opener.getAttribute( 'data-fxui-fill' ) || '{}' ); } catch ( err ) {}
				Object.keys( fill ).forEach( function ( name ) {
					var val = fill[ name ];
					form.querySelectorAll( '[name="' + name + '"]' ).forEach( function ( f ) {
						if ( f.type === 'checkbox' ) {
							f.checked = !! val && val !== 'no';
						} else if ( f.type === 'radio' ) {
							f.checked = f.value === String( val );
						} else if ( f.tagName === 'SELECT' && val && typeof val === 'object' ) {
							if ( ! f.querySelector( 'option[value="' + val.id + '"]' ) ) {
								var o = new Option( val.label, val.id, true, true );
								o.setAttribute( 'data-fxui-added', '1' );
								f.appendChild( o );
							}
							f.value = String( val.id );
						} else {
							f.value = val === null ? '' : String( val );
						}
						if ( window.jQuery ) { window.jQuery( f ).trigger( 'change.select2' ); }
					} );
				} );
				dlg.querySelectorAll( '[data-fxui-text]' ).forEach( function ( el ) {
					var key = el.getAttribute( 'data-fxui-text' );
					el.textContent = fill[ key ] !== undefined ? fill[ key ] : el.getAttribute( 'data-fxui-default' ) || '';
				} );
				dlg.querySelectorAll( '[data-fxui-if]' ).forEach( function ( el ) {
					el.hidden = ! fill[ el.getAttribute( 'data-fxui-if' ) ];
				} );
				refreshWhen( form );
			}
			dlg.showModal();
			var first = dlg.querySelector( '[autofocus], input:not([type="hidden"]):not(:disabled), select, textarea' );
			if ( first ) { first.focus(); }
			return;
		}
		var closer = e.target.closest( '[data-fxui-close]' );
		if ( closer ) {
			var d = closer.closest( 'dialog' );
			if ( d ) { e.preventDefault(); d.close(); }
		}
		if ( e.target.tagName === 'DIALOG' && e.target.classList.contains( 'fxui-dialog' ) ) {
			e.target.close(); // click on the dimmed backdrop
		}
	} );

	// Buttons that ask first: data-fxui-confirm="Remove this rule?" — a second click within 4 s goes ahead.
	document.addEventListener( 'click', function ( e ) {
		var b = e.target.closest( '[data-fxui-confirm]' );
		if ( ! b ) { return; }
		if ( b.dataset.fxuiArmed ) { return; }
		e.preventDefault();
		b.dataset.fxuiArmed = '1';
		var label = b.innerHTML; // keeps an icon-only button's icon
		b.textContent = b.getAttribute( 'data-fxui-confirm' );
		setTimeout( function () { delete b.dataset.fxuiArmed; b.innerHTML = label; }, 4000 );
	}, true );

	// Toasts hide themselves.
	document.querySelectorAll( '.fxui-toast' ).forEach( function ( t ) {
		setTimeout( function () { t.classList.add( 'is-gone' ); }, 3800 );
	} );
}() );


/* Overview: search the plugin cards. */
( function () {
	document.querySelectorAll( '[data-fxui-filter]' ).forEach( function ( box ) {
		var home = box.closest( '.fxui-home' );
		if ( ! home ) { return; }
		var none = home.querySelector( '.fxui-home__none' );
		box.addEventListener( 'input', function () {
			var q = box.value.trim().toLowerCase();
			var shown = 0;
			home.querySelectorAll( box.getAttribute( 'data-fxui-filter' ) ).forEach( function ( card ) {
				var on = ! q || ( card.getAttribute( 'data-fxui-name' ) || '' ).indexOf( q ) > -1;
				card.hidden = ! on;
				shown += on ? 1 : 0;
			} );
			if ( none ) { none.hidden = shown > 0; }
		} );
	} );
}() );
