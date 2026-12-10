var expect = require( 'chai' ).expect,
	fs = require( 'fs' ),
	path = require( 'path' ),
	JSDOM = require( 'jsdom' ).JSDOM;

var source = fs.readFileSync( path.join( __dirname, '../../js/webfont.js' ), 'utf8' );

// The stylesheet URL the bundled loader requests for an endpoint. Mirrors
// Jetpack_Google_Font_Provider::get_fonts_api_url() in providers/google.php.
function stylesheetUrl( apiUrl ) {
	var dom = new JSDOM( '<html><head></head><body></body></html>', { runScripts: 'outside-only' } );
	dom.window.WebFontConfig = { api_url: apiUrl };
	dom.window.eval( source );
	dom.window.WebFont.load( { google: { families: [ 'Cabin:r:latin,latin-ext' ] }, classes: false, events: false } );
	var links = dom.window.document.querySelectorAll( 'link[rel="stylesheet"]' );
	var hrefs = Array.prototype.map.call( links, function( link ) {
		return link.getAttribute( 'href' );
	} );
	dom.window.close();
	expect( hrefs ).to.have.length( 1 );
	return hrefs[ 0 ];
}

// One row per endpoint shape the README documents for custom_fonts_google_fonts_api_url.
var endpoints = [
	[ 'a plain endpoint', 'https://fonts.googleapis.com/css', 'https://fonts.googleapis.com/css?family=Cabin:r&subset=latin,latin-ext' ],
	[ 'an endpoint with a query', '/proxy?source=custom-fonts', '/proxy?source=custom-fonts&family=Cabin:r&subset=latin,latin-ext' ],
	[ 'a legacy base ending in ?family=', '//proxy.example.org/css?family=', '//proxy.example.org/css?family=Cabin:r&subset=latin,latin-ext' ],
	[ 'a legacy base ending in &family=', 'https://example.org/fonts?source=custom-fonts&family=', 'https://example.org/fonts?source=custom-fonts&family=Cabin:r&subset=latin,latin-ext' ],
];

describe( 'bundled Web Font Loader', function() {
	endpoints.forEach( function( row ) {
		it( 'builds the stylesheet URL for ' + row[ 0 ], function() {
			expect( stylesheetUrl( row[ 1 ] ) ).to.equal( row[ 2 ] );
		} );
	} );
} );
