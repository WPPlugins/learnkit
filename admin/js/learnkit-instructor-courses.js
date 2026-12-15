/**
 * LearnKit — Instructors: courses-per-instructor modal.
 */
/* global learnkitInstructorCourses */
( function () {
	var ajaxUrl = learnkitInstructorCourses.ajaxUrl;
	var nonce   = learnkitInstructorCourses.nonce;
	var modal   = document.getElementById( 'lk-ic-modal' );
	var titleEl = document.getElementById( 'lk-ic-title' );
	var statsEl = document.getElementById( 'lk-ic-stats' );
	var listEl  = document.getElementById( 'lk-ic-list' );
	var closeBtn= modal.querySelector( '.lk-ic-close' );

	function open()  { modal.classList.add( 'is-open' ); }
	function close() { modal.classList.remove( 'is-open' ); }
	closeBtn.addEventListener( 'click', close );
	modal.addEventListener( 'click', function ( e ) { if ( e.target === modal ) close(); } );
	document.addEventListener( 'keydown', function ( e ) { if ( 'Escape' === e.key && modal.classList.contains( 'is-open' ) ) close(); } );

	function escapeHtml( s ) { return String( s ).replace( /[&<>"']/g, function ( c ) { return ({ '&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;' }[ c ]); } ); }

	var labels = {
		publish: learnkitInstructorCourses.i18n.published,
		draft:   learnkitInstructorCourses.i18n.draft,
		pending: learnkitInstructorCourses.i18n.pending,
		private: learnkitInstructorCourses.i18n.private,
		future:  learnkitInstructorCourses.i18n.scheduled
	};
	var order = [ 'publish', 'pending', 'draft', 'private', 'future' ];

	document.addEventListener( 'click', function ( e ) {
		var btn = e.target.closest( '.lk-ic-pill' );
		if ( ! btn ) return;
		e.preventDefault();
		var uid  = parseInt( btn.getAttribute( 'data-uid' ), 10 );
		var name = btn.getAttribute( 'data-name' ) || '';
		titleEl.textContent = name;
		statsEl.innerHTML  = '';
		listEl.innerHTML   = '<p class="lk-ic-empty" style="color:#94a3b8;font-size:13px;text-align:center;padding:18px 0;">' + learnkitInstructorCourses.i18n.loading + '</p>';
		open();

		var fd = new FormData();
		fd.append( 'action', 'learnkit_instructor_courses' );
		fd.append( 'nonce',  nonce );
		fd.append( 'user_id', uid );
		fetch( ajaxUrl, { method: 'POST', credentials: 'same-origin', body: fd } )
			.then( function ( r ) { return r.json(); } )
			.then( function ( res ) {
				if ( ! res.success ) {
					listEl.innerHTML = '<p style="color:#b91c1c;text-align:center;padding:18px 0;font-size:13px;">' + escapeHtml( ( res.data && res.data.message ) || 'Could not load courses.' ) + '</p>';
					return;
				}
				renderStats( res.data.by_status || {}, res.data.total || 0 );
				renderList( res.data.by_status || {} );
			} );
	} );

	function renderStats( by, total ) {
		var counts = { publish: 0, pending: 0, draft: 0, other: 0 };
		Object.keys( by ).forEach( function ( s ) {
			if ( s === 'publish' || s === 'pending' || s === 'draft' ) counts[ s ] += by[ s ].length;
			else counts.other += by[ s ].length;
		} );
		var cells = [
			{ num: total,           lbl: learnkitInstructorCourses.i18n.total },
			{ num: counts.publish,  lbl: learnkitInstructorCourses.i18n.published },
			{ num: counts.pending,  lbl: learnkitInstructorCourses.i18n.pending },
			{ num: counts.draft,    lbl: learnkitInstructorCourses.i18n.draft }
		];
		statsEl.innerHTML = cells.map( function ( c ) {
			return '<div class="lk-ic-stat"><span class="lk-ic-stat-num">' + c.num + '</span><span class="lk-ic-stat-lbl">' + escapeHtml( c.lbl ) + '</span></div>';
		} ).join( '' );
	}

	function renderList( by ) {
		var html = '';
		var any  = false;
		order.concat( Object.keys( by ).filter( function ( k ) { return order.indexOf( k ) === -1; } ) ).forEach( function ( s ) {
			var rows = by[ s ];
			if ( ! rows || ! rows.length ) return;
			any = true;
			html += '<div class="lk-ic-section-title">' + escapeHtml( labels[ s ] || s ) + ' (' + rows.length + ')</div>';
			rows.forEach( function ( r ) {
				html += '<div class="lk-ic-row">'
					+   '<div>'
					+     '<div class="lk-ic-row-title">' + escapeHtml( r.title )
					+       '<span class="lk-ic-pill-status ' + escapeHtml( r.status ) + '">' + escapeHtml( labels[ r.status ] || r.status ) + '</span>'
					+     '</div>'
					+     '<div class="lk-ic-row-meta">' + escapeHtml( r.date ) + '</div>'
					+   '</div>'
					+   '<div class="lk-ic-row-actions">'
					+     ( r.view ? '<a href="' + r.view + '" target="_blank" rel="noopener">' + learnkitInstructorCourses.i18n.view + '</a>' : '' )
					+     ( r.edit ? '<a href="' + r.edit + '">' + learnkitInstructorCourses.i18n.edit + '</a>' : '' )
					+   '</div>'
					+ '</div>';
			} );
		} );
		listEl.innerHTML = any ? html : '<p style="color:#94a3b8;font-size:13px;text-align:center;padding:18px 0;">' + learnkitInstructorCourses.i18n.thisInstructorHasNo + '</p>';
	}
} )();
