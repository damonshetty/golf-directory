( function ( blocks, el, SSR ) {
	var names = { 'site-header': 'Site header', 'site-footer': 'Site footer', 'home-hero': 'Home: hero and search', 'home-types': 'Home: browse by type', 'home-map': 'Home: map', 'home-recent': 'Home: recently updated', 'home-places': 'Home: counties and towns', 'listings': 'Listings and search results', 'venue': 'Listing details', 'location': 'Location page' };
	Object.keys( names ).forEach( function ( k ) {
		blocks.registerBlockType( 'dirs/' + k, {
			apiVersion: 2, title: names[ k ], category: 'theme', icon: 'location-alt', supports: { html: false },
			edit: function () { return el.createElement( 'div', { style: { pointerEvents: 'none' } }, el.createElement( SSR, { block: 'dirs/' + k } ) ); },
			save: function () { return null; }
		} );
	} );
} )( window.wp.blocks, window.wp.element, window.wp.serverSideRender );
