( function () {
	var box = document.getElementById( 'fs-monitor' );
	var url = ( window.flowstateBoard || {} ).url;
	function refresh() {
		if ( document.hidden ) { return; }
		fetch( url, { credentials: 'same-origin' } )
			.then( function ( r ) { return r.ok ? r.text() : null; } )
			.then( function ( t ) { if ( t ) { box.innerHTML = t; } } )
			.catch( function () {} );
	}
	setInterval( refresh, 15000 );
	document.addEventListener( 'visibilitychange', refresh );
}() );
