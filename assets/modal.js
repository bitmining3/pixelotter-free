/**
 * PixelOtter: folder tree in the WordPress media window.
 * Plain JavaScript on purpose (no build step): it only extends wp.media.
 */
( function ( wp ) {
	'use strict';

	if ( ! wp || ! wp.media || ! wp.media.view || ! wp.media.view.AttachmentsBrowser ) {
		return;
	}
	var __ = wp.i18n.__;
	var _n = wp.i18n._n;
	var sprintf = wp.i18n.sprintf;
	var NUMBER = new Intl.NumberFormat( document.documentElement.lang || undefined );

	// Folder that is open: used to file what the person uploads from the window.
	var current = '';

	function load() {
		return wp.apiFetch( { path: '/pixelpup/v1/folders' } );
	}

	function el( tag, cls, text ) {
		var node = document.createElement( tag );
		if ( cls ) { node.className = cls; }
		if ( text !== undefined ) { node.textContent = text; }
		return node;
	}

	/** One row of the tree. */
	function row( label, count, value, depth, opts ) {
		var li = el( 'li', 'pp-m-item' );
		var line = el( 'div', 'pp-m-line' );
		line.style.paddingInlineStart = ( 8 + depth * 14 ) + 'px';
		if ( opts.toggle ) {
			var t = el( 'button', 'pp-m-toggle', opts.open ? '▾' : '▸' );
			t.type = 'button';
			t.setAttribute( 'aria-label', opts.open ? __( 'Collapse', 'pixelotter' ) : __( 'Expand', 'pixelotter' ) );
			t.addEventListener( 'click', function ( e ) { e.stopPropagation(); opts.toggle(); } );
			line.appendChild( t );
		} else {
			line.appendChild( el( 'span', 'pp-m-toggle pp-m-blank' ) );
		}
		var b = el( 'button', 'pp-m-name' + ( current === value ? ' is-current' : '' ) );
		b.type = 'button';
		b.title = label;
		if ( opts.color ) {
			var dot = el( 'span', 'pp-m-dot' );
			dot.style.background = opts.color;
			b.appendChild( dot );
		}
		b.appendChild( el( 'span', 'pp-m-label', label ) );
		b.appendChild( el( 'span', 'pp-m-count', NUMBER.format( count ) ) );
		b.addEventListener( 'click', function () { opts.select( value ); } );
		line.appendChild( b );
		li.appendChild( line );
		return li;
	}

	/** Header strip of the tree: logo, name and edition. Only ours, so nothing in WordPress can break it. */
	function head() {
		var edition = ( window.pixelpupModal && window.pixelpupModal.edition ) || 'pro';
		var box = el( 'div', 'pp-m-head' );
		box.innerHTML = '<svg width="20" height="20" viewBox="0 0 32 32" aria-hidden="true"><rect x="2" y="6" width="28" height="22" rx="4" fill="#F28C38"/><path d="M5 5 L12 5 L9 13 Z" fill="#F28C38"/><path d="M27 5 L20 5 L23 13 Z" fill="#F28C38"/><rect x="9" y="14" width="4" height="4" fill="#1B2236"/><rect x="19" y="14" width="4" height="4" fill="#1B2236"/><rect x="14" y="20" width="4" height="3" fill="#1B2236"/></svg>';
		box.appendChild( el( 'strong', 'pp-m-brand', 'PixelOtter' ) );
		box.appendChild( el( 'span', 'pp-m-edition' + ( 'free' === edition ? ' is-free' : '' ), 'free' === edition ? __( 'Free', 'pixelotter' ) : __( 'Pro', 'pixelotter' ) ) );
		return box;
	}

	var Parent = wp.media.view.AttachmentsBrowser;

	wp.media.view.AttachmentsBrowser = Parent.extend( {
		initialize: function () {
			Parent.prototype.initialize.apply( this, arguments );
			this.pixelpupOpen = {};
			this.pixelpupData = null;
			this.on( 'ready', this.pixelpupMount, this );
			var self = this;
			setTimeout( function () { self.pixelpupMount(); }, 0 ); // For versions that do not fire "ready" here.
		},

		pixelpupMount: function () {
			// Only inside the media window (frames with a modal). The native Media Library page has its own layout.
			if ( this.pixelpupTree || ! this.$el || ! this.controller || ! this.controller.modal ) { return; }
			var self = this;
			this.pixelpupTree = el( 'nav', 'pp-m-tree' );
			this.pixelpupTree.setAttribute( 'aria-label', __( 'Folders', 'pixelotter' ) );
			this.$el.addClass( 'pp-m-has-tree' ).prepend( this.pixelpupTree );
			// One accent colour for the window (see modal.css): only windows that show our tree.
			var modalEl = this.$el.closest( '.media-modal' );
			if ( modalEl.length ) { modalEl.addClass( 'pp-themed' ); }
			this.pixelpupTree.appendChild( el( 'p', 'pp-m-note', __( 'Loading…', 'pixelotter' ) ) );
			load().then( function ( data ) {
				self.pixelpupData = data;
				self.pixelpupDraw();
			} ).catch( function () {
				self.pixelpupTree.innerHTML = '';
				self.pixelpupTree.appendChild( el( 'p', 'pp-m-note', __( 'Could not load the folders.', 'pixelotter' ) ) );
			} );
		},

		pixelpupSelect: function ( value ) {
			current = value;
			var lib = this.collection;
			if ( lib && lib.props ) {
				lib.props.set( { pixelpup_folder: value } );
			}
			this.pixelpupDraw();
		},

		pixelpupDraw: function () {
			var self = this;
			var d = this.pixelpupData;
			if ( ! d || ! this.pixelpupTree ) { return; }
			this.pixelpupTree.innerHTML = '';
			this.pixelpupTree.appendChild( head() );
			var ul = el( 'ul', 'pp-m-list' );
			var select = function ( v ) { self.pixelpupSelect( v ); };
			ul.appendChild( row( __( 'All media', 'pixelotter' ), d.all, '', 0, { select: select } ) );
			ul.appendChild( row( __( 'Unfiled', 'pixelotter' ), d.unfiled, 'none', 0, { select: select } ) );
			var walk = function ( parent, depth ) {
				d.folders.filter( function ( f ) { return f.parent === parent; } ).forEach( function ( f ) {
					var kids = d.folders.some( function ( k ) { return k.parent === f.id; } );
					var open = self.pixelpupOpen[ f.id ] === undefined ? depth < 1 : self.pixelpupOpen[ f.id ];
					ul.appendChild( row( f.name, f.total, String( f.id ), depth, {
						select: select,
						color: f.color,
						open: open,
						toggle: kids ? function () { self.pixelpupOpen[ f.id ] = ! open; self.pixelpupDraw(); } : null
					} ) );
					if ( kids && open ) { walk( f.id, depth + 1 ); }
				} );
			};
			walk( 0, 0 );
			this.pixelpupTree.appendChild( ul );
			var hit = d.folders.filter( function ( f ) { return String( f.id ) === current; } )[ 0 ];
			this.pixelpupTree.appendChild( el( 'p', 'pp-m-hint', hit
				? sprintf( /* translators: %s: folder name */ __( 'Files you drop in this window go into “%s”.', 'pixelotter' ), hit.name )
				: __( 'Files you drop in this window stay unfiled. Open a folder first to file them there.', 'pixelotter' ) ) );
		}
	} );

	// Uploads made from the window go to the folder that is open.
	if ( wp.Uploader && wp.Uploader.prototype ) {
		var init = wp.Uploader.prototype.init;
		wp.Uploader.prototype.init = function () {
			if ( init ) { init.apply( this, arguments ); }
			if ( this.uploader && this.uploader.bind ) {
				this.uploader.bind( 'BeforeUpload', function ( up ) {
					up.settings.multipart_params = up.settings.multipart_params || {};
					if ( current && current !== 'none' ) {
						up.settings.multipart_params.pixelpup_folder = current;
					} else {
						delete up.settings.multipart_params.pixelpup_folder;
					}
				} );
			}
		};
	}
}( window.wp ) );
