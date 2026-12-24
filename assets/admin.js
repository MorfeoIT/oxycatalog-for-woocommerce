/**
 * The catalogue screen.
 *
 * Two jobs. Ticking a category ticks everything under it, because "Tools and
 * its subcategories" is what people mean when they tick Tools. And the estimate
 * moves as boxes are ticked, so the cost of a selection is visible while it is
 * being made rather than after a page reload.
 *
 * The arithmetic is not written out here. Its coefficients come from PHP, where
 * they were fitted to measured runs: two copies of a calculation are two
 * calculations, and the day they disagree the screen promises eighty pages and
 * the file arrives with two hundred.
 */
( function () {
	'use strict';

	var form = document.getElementById( 'oxycatalog-form' );
	var box = document.getElementById( 'oxycatalog-estimate' );

	if ( ! form || ! box || typeof window.oxycatalogModel === 'undefined' ) {
		return;
	}

	var model = window.oxycatalogModel;
	var line = box.querySelector( '.oxycatalog-estimate-line' );
	var images = form.querySelector( '.oxycatalog-images' );
	var childrenToggle = form.querySelector( 'input[name="include_children"]' );

	function boxes() {
		return Array.prototype.slice.call(
			form.querySelectorAll( 'input[name="category_ids[]"]' )
		);
	}

	/** Every checkbox nested under this one's list item. */
	function descendants( checkbox ) {
		var item = checkbox.closest( 'li' );

		if ( ! item ) {
			return [];
		}

		return Array.prototype.slice.call(
			item.querySelectorAll( 'ul input[type="checkbox"]' )
		);
	}

	function rows() {
		var ticked = boxes().filter( function ( b ) {
			return b.checked;
		} );

		// Nothing ticked means the whole shop, which is every category's own
		// count added up — the same rule the server applies.
		var counted = ticked.length ? ticked : boxes();
		var total = 0;

		counted.forEach( function ( b ) {
			total += parseInt( b.dataset.count || '0', 10 );
		} );

		return total;
	}

	function update() {
		var withImages = images ? images.checked : false;
		var m = withImages ? model.estimate.withImages : model.estimate.withoutImages;
		var n = rows();

		if ( ! n ) {
			line.textContent = model.strings.nothing;
			box.classList.remove( 'is-too-big' );
			return;
		}

		var pages = Math.max( 1, Math.ceil( n / m.rowsPerPage ) );
		var seconds = ( n * m.msPerRow ) / 1000;
		// What the admin request already holds is added, exactly as the server
		// does it: the measured model covers the PDF engine, not WordPress.
		var inUse = model.inUseMb || 0;
		var memory = inUse + model.estimate.base.memoryMb + n * m.mbPerRow;

		var text = model.strings.summary
			.replace( '%1$s', n.toLocaleString() )
			.replace( '%2$s', pages.toLocaleString() )
			.replace( '%3$s', seconds.toFixed( 1 ) )
			.replace( '%4$s', Math.round( memory ).toLocaleString() );

		var tooBig = model.memoryMb > 0 && memory > model.memoryMb * 0.9;

		line.textContent = tooBig ? text + ' ' + model.strings.tooBig : text;
		box.classList.toggle( 'is-too-big', tooBig );
	}

	/*
	 * I due bottoni «spunta tutte» e «togli tutte».
	 *
	 * Delegato sul modulo invece che legato ai due bottoni: la schermata li
	 * disegna una volta sola, ma un ascoltatore sul contenitore continua a
	 * funzionare anche il giorno che l'albero venisse ridisegnato.
	 *
	 * Cambiare `checked` da codice NON fa scattare l'evento change, quindi la
	 * stima va aggiornata a mano: senza questa riga i bottoni spuntano tutto e
	 * la schermata continua a dichiarare le pagine di prima.
	 */
	form.addEventListener( 'click', function ( event ) {
		var button = event.target;

		if ( ! button || ! button.hasAttribute || ! button.hasAttribute( 'data-oxycatalog-tick' ) ) {
			return;
		}

		var wanted = '1' === button.getAttribute( 'data-oxycatalog-tick' );

		boxes().forEach( function ( box ) {
			box.checked = wanted;
		} );

		update();
	} );

	form.addEventListener( 'change', function ( event ) {
		var target = event.target;

		if ( target.name === 'category_ids[]' && childrenToggle && childrenToggle.checked ) {
			descendants( target ).forEach( function ( child ) {
				child.checked = target.checked;
			} );
		}

		update();
	} );

	update();
} )();
