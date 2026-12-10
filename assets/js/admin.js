( function () {
	'use strict';

	var cfg = window.wmguruAdmin;
	var form = document.getElementById( 'wmguru-form' );
	if ( ! cfg || ! form ) {
		return;
	}

	/* ---------- Media picker for the logo layer ---------- */
	form.querySelectorAll( '.wmguru-media' ).forEach( function ( box ) {
		var input = box.querySelector( 'input[type="hidden"]' );
		var img = box.querySelector( '.wmguru-media-preview' );
		var clear = box.querySelector( '.wmguru-media-clear' );

		box.querySelector( '.wmguru-media-pick' ).addEventListener( 'click', function () {
			var frame = wp.media( {
				title: cfg.i18n.chooseImage,
				button: { text: cfg.i18n.useImage },
				library: { type: 'image' },
				multiple: false,
			} );
			frame.on( 'select', function () {
				var item = frame.state().get( 'selection' ).first().toJSON();
				var sizes = item.sizes || {};
				input.value = item.id;
				img.src = ( sizes.medium || sizes.full || item ).url;
				img.hidden = false;
				clear.hidden = false;
				schedulePreview();
			} );
			frame.open();
		} );

		clear.addEventListener( 'click', function () {
			input.value = '0';
			img.hidden = true;
			clear.hidden = true;
			schedulePreview();
		} );
	} );

	/* ---------- Live preview ---------- */
	var previewImg = document.getElementById( 'wmguru-preview-img' );
	var previewMsg = document.getElementById( 'wmguru-preview-msg' );
	var previewLabel = document.getElementById( 'wmguru-preview-label' );
	var previewReset = document.getElementById( 'wmguru-preview-reset' );
	var previewId = 0;
	var timer = null;
	var seq = 0;

	function post( action, extra ) {
		var data = new FormData( form );
		// The settings form already carries options.php's own "action" field; override it.
		data.set( 'action', action );
		data.set( 'nonce', cfg.nonce );
		Object.keys( extra || {} ).forEach( function ( k ) {
			data.set( k, extra[ k ] );
		} );
		return fetch( cfg.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: data } ).then( function ( r ) {
			return r.json();
		} );
	}

	function renderPreview() {
		var mine = ++seq;
		previewMsg.textContent = cfg.i18n.rendering;
		post( 'wmguru_preview', { preview_id: previewId } )
			.then( function ( res ) {
				if ( mine !== seq ) {
					return;
				}
				if ( res && res.success ) {
					previewImg.src = res.data.src;
					previewMsg.textContent = res.data.notice || '';
				} else {
					previewMsg.textContent = ( res && res.data && res.data.message ) || cfg.i18n.previewFailed;
				}
			} )
			.catch( function () {
				if ( mine === seq ) {
					previewMsg.textContent = cfg.i18n.previewFailed;
				}
			} );
	}

	function schedulePreview() {
		clearTimeout( timer );
		timer = setTimeout( renderPreview, 350 );
	}

	form.addEventListener( 'input', schedulePreview );
	form.addEventListener( 'change', schedulePreview );

	document.getElementById( 'wmguru-preview-pick' ).addEventListener( 'click', function () {
		var frame = wp.media( {
			title: cfg.i18n.chooseImage,
			button: { text: cfg.i18n.useImage },
			library: { type: 'image' },
			multiple: false,
		} );
		frame.on( 'select', function () {
			var item = frame.state().get( 'selection' ).first().toJSON();
			previewId = item.id;
			previewLabel.textContent = item.title || '#' + item.id;
			previewReset.hidden = false;
			renderPreview();
		} );
		frame.open();
	} );

	previewReset.addEventListener( 'click', function () {
		previewId = 0;
		previewLabel.textContent = cfg.i18n.sampleImage;
		previewReset.hidden = true;
		renderPreview();
	} );

	/* ---------- Delivery test / cache purge ---------- */
	form.querySelectorAll( '[data-wmguru-action]' ).forEach( function ( button ) {
		button.addEventListener( 'click', function () {
			var result = button.parentNode.querySelector( '.wmguru-action-result' );
			result.textContent = cfg.i18n.working;
			button.disabled = true;
			post( button.getAttribute( 'data-wmguru-action' ) )
				.then( function ( res ) {
					result.textContent = ( res && res.data && res.data.message ) || '';
					if ( res && res.success && button.getAttribute( 'data-reload' ) ) {
						setTimeout( function () {
							window.location.reload();
						}, 700 );
					}
				} )
				.catch( function () {
					result.textContent = cfg.i18n.requestFailed;
				} )
				.then( function () {
					button.disabled = false;
				} );
		} );
	} );

	/* ---------- Prepare the whole library ---------- */
	var warmAll = document.getElementById( 'wmguru-warm-all' );
	var warmStop = document.getElementById( 'wmguru-warm-stop' );
	var warmBox = document.getElementById( 'wmguru-warm-progress' );
	var warmBar = document.getElementById( 'wmguru-warm-bar' );
	var warmText = document.getElementById( 'wmguru-warm-text' );
	var warming = false;

	function format( template, values ) {
		return values.reduce( function ( out, value, i ) {
			return out.replace( '%' + ( i + 1 ) + '$s', Number( value ).toLocaleString() );
		}, template );
	}

	function warmFinish( message ) {
		warming = false;
		warmAll.disabled = false;
		warmStop.hidden = true;
		warmText.textContent = message;
	}

	if ( warmAll ) {
		warmAll.addEventListener( 'click', function () {
			var total = 0;
			var done = { images: 0, generated: 0, failed: 0 };

			warming = true;
			warmAll.disabled = true;
			warmStop.hidden = false;
			warmBox.hidden = false;
			warmBar.removeAttribute( 'value' );
			warmText.textContent = cfg.i18n.working;

			( function step( before ) {
				if ( ! warming ) {
					warmFinish( cfg.i18n.warmStopped );
					return;
				}
				post( 'wmguru_warm_library', { before: before } )
					.then( function ( res ) {
						if ( ! res || ! res.success ) {
							warmFinish( ( res && res.data && res.data.message ) || cfg.i18n.requestFailed );
							return;
						}
						var d = res.data;
						if ( typeof d.total !== 'undefined' ) {
							total = d.total;
						}
						done.images += d.images;
						done.generated += d.generated;
						done.failed += d.failed;
						if ( total > 0 ) {
							warmBar.max = total;
							warmBar.value = Math.min( total, done.images );
						}
						warmText.textContent = format( cfg.i18n.warmProgress, [ Math.min( total, done.images ), total ] );
						if ( d.done ) {
							warmBar.value = warmBar.max;
							warmFinish( format( cfg.i18n.warmDone, [ done.images, done.generated, done.failed ] ) );
							return;
						}
						step( d.next );
					} )
					.catch( function () {
						warmFinish( cfg.i18n.requestFailed );
					} );
			} )( 0 );
		} );

		warmStop.addEventListener( 'click', function () {
			warming = false;
			warmStop.hidden = true;
		} );
	}

	renderPreview();
} )();
