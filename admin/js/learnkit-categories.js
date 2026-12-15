/**
 * LearnKit — Course categories and tags: add / edit / delete terms.
 */
/* global learnkitCategories */
(function($){
	// All translated strings defined upfront — never use _e() or esc_html_e() inside JS.
	var i18n = {
		addHeading    : learnkitCategories.i18n.addNew,
		editHeading   : learnkitCategories.i18n.edit,
		addBtn        : learnkitCategories.i18n.add,
		updateBtn     : learnkitCategories.i18n.update,
		savingBtn     : learnkitCategories.i18n.saving,
		nameRequired  : learnkitCategories.i18n.nameIsRequired,
		addedOk       : learnkitCategories.i18n.addedSuccessfully,
		updatedOk     : learnkitCategories.i18n.updatedSuccessfully,
		saveError     : learnkitCategories.i18n.errorSavingPleaseTry,
		deleteError   : learnkitCategories.i18n.couldNotDelete,
		reqFailed     : learnkitCategories.i18n.requestFailedPleaseTry,
		editLabel     : learnkitCategories.i18n.edit2,
		deleteLabel   : learnkitCategories.i18n.delete,
		deleteSuffix  : learnkitCategories.i18n.coursesUseItAnd,
		colName       : learnkitCategories.i18n.name,
		colSlug       : learnkitCategories.i18n.slug,
		colParent     : learnkitCategories.i18n.parent,
		colCount      : learnkitCategories.i18n.count,
		colActions    : learnkitCategories.i18n.actions,
	};

	var nonce        = learnkitCategories.termNonce;
	var taxonomy     = learnkitCategories.taxonomy;
	var hierarchical = learnkitCategories.hierarchical;
	var editingId    = 0;

	// ── Form helpers ───────────────────────────────────────────────────────
	function resetForm() {
		editingId = 0;
		$('#lk-term-id').val(0);
		$('#lk-term-name, #lk-term-slug, #lk-term-desc').val('');
		if (hierarchical) $('#lk-term-parent').val(0);
		$('#lk-form-heading').text(i18n.addHeading);
		$('#lk-term-submit').text(i18n.addBtn);
		$('#lk-term-cancel').hide();
		hideMsgBox();
		$('#lk-term-name').focus();
	}

	function showMsg(msg, type) {
		$('#lk-term-msg').text(msg)
			.removeClass('lk-msg-success lk-msg-error')
			.addClass(type === 'success' ? 'lk-msg-success' : 'lk-msg-error')
			.show();
	}

	function hideMsgBox() { $('#lk-term-msg').hide().text(''); }

	// ── Build a table row from AJAX term data ──────────────────────────────
	function buildRow(term) {
		var descHtml = term.description
			? '<p class="lk-cell-meta">' + $('<span>').text(term.description.substring(0,60)).html() + '</p>'
			: '';
		var parentText = hierarchical
			? ( $('#lk-term-parent option[value="' + term.parent + '"]').text() || '—' )
			: '';
		var $tr = $('<tr>').attr({
			'data-term-id' : term.term_id,
			'data-name'    : term.name,
			'data-slug'    : term.slug,
			'data-parent'  : term.parent,
			'data-desc'    : term.description,
		});
		$tr.append( $('<td>').html( '<strong class="lk-term-name">' + $('<span>').text(term.name).html() + '</strong>' + descHtml ) );
		$tr.append( $('<td>').html( '<code class="lk-term-slug">' + $('<span>').text(term.slug).html() + '</code>' ) );
		if (hierarchical) { $tr.append( $('<td>').text(parentText) ); }
		$tr.append( $('<td class="lk-col-center">').html( '<span class="lk-count-badge">' + ( parseInt(term.count,10) || 0 ) + '</span>' ) );
		$tr.append( $('<td class="lk-col-actions">').html(
			'<div class="lk-action-cell">' +
			'<button type="button" class="lk-action-icon-btn lk-term-edit-btn" title="' + i18n.editLabel + '"><span class="dashicons dashicons-edit"></span></button>' +
			'<div class="lk-dots-wrap">' +
			'<button type="button" class="lk-dots-btn">•••</button>' +
			'<div class="lk-dots-menu">' +
			'<button type="button" class="lk-term-edit-btn"><span class="dashicons dashicons-edit"></span> ' + i18n.editLabel + '</button>' +
			'<hr>' +
			'<button type="button" class="lk-term-delete-btn lk-menu-danger"><span class="dashicons dashicons-trash"></span> ' + i18n.deleteLabel + '</button>' +
			'</div></div></div>'
		) );
		return $tr;
	}

	// ── Edit click ─────────────────────────────────────────────────────────
	$(document).on('click', '.lk-term-edit-btn', function(){
		var $row = $(this).closest('tr');
		if ( ! $row.length ) return;
		editingId = parseInt($row.data('term-id'), 10);
		$('#lk-term-id').val(editingId);
		$('#lk-term-name').val($row.data('name'));
		$('#lk-term-slug').val($row.data('slug'));
		$('#lk-term-desc').val($row.data('desc'));
		if (hierarchical) $('#lk-term-parent').val($row.data('parent'));
		$('#lk-form-heading').text(i18n.editHeading);
		$('#lk-term-submit').text(i18n.updateBtn);
		$('#lk-term-cancel').show();
		hideMsgBox();
		$('.lk-dots-menu.open').removeClass('open');
		$('.lk-taxonomy-form-panel')[0].scrollIntoView({behavior:'smooth', block:'start'});
		$('#lk-term-name').focus();
	});

	// ── Cancel edit ────────────────────────────────────────────────────────
	$('#lk-term-cancel').on('click', resetForm);

	// ── Form submit ────────────────────────────────────────────────────────
	$('#lk-term-form').on('submit', function(e){
		e.preventDefault();
		var name = $('#lk-term-name').val().trim();
		if (!name) {
			showMsg(i18n.nameRequired, 'error');
			$('#lk-term-name').focus();
			return;
		}

		var isEditing = editingId > 0;
		var $btn = $('#lk-term-submit').prop('disabled', true).text(i18n.savingBtn);
		hideMsgBox();

		$.post(learnkitAdmin.ajaxUrl, {
			action      : 'learnkit_save_term',
			nonce       : nonce,
			taxonomy    : taxonomy,
			term_id     : editingId,
			name        : name,
			slug        : $('#lk-term-slug').val().trim(),
			description : $('#lk-term-desc').val().trim(),
			parent      : hierarchical ? parseInt($('#lk-term-parent').val(), 10) : 0,
		})
		.done(function(res){
			if (!res.success) {
				showMsg(res.data || i18n.saveError, 'error');
				return;
			}
			var term   = res.data;
			var $table = $('#lk-terms-table');
			var $exist = $table.find('tr[data-term-id="' + term.term_id + '"]');
			var $newRow = buildRow(term);

			if ($exist.length) {
				$exist.replaceWith($newRow);
			} else if ($table.length) {
				$table.find('tbody').append($newRow);
			} else {
				// First ever term — build the table dynamically, no page reload needed
				var headCols = '<th>' + i18n.colName + '</th>' +
				               '<th>' + i18n.colSlug + '</th>' +
				               ( hierarchical ? '<th>' + i18n.colParent + '</th>' : '' ) +
				               '<th class="lk-col-center">' + i18n.colCount + '</th>' +
				               '<th class="lk-col-actions">' + i18n.colActions + '</th>';
				var $newTable = $('<table class="lk-data-table" id="lk-terms-table">')
					.append( $('<thead>').append( $('<tr>').html(headCols) ) )
					.append( $('<tbody>').append($newRow) );
				$('.lk-taxonomy-table-panel .lk-empty-state--sm').replaceWith($newTable);
			}

			$('.lk-tax-count strong').text($('#lk-terms-table tbody tr').length);
			showMsg(isEditing ? i18n.updatedOk : i18n.addedOk, 'success');
			resetForm();
		})
		.fail(function(){ showMsg(i18n.reqFailed, 'error'); })
		.always(function(){ $btn.prop('disabled', false).text(editingId > 0 ? i18n.updateBtn : i18n.addBtn); });
	});

	// ── Delete ─────────────────────────────────────────────────────────────
	$(document).on('click', '.lk-term-delete-btn', function(){
		var $row  = $(this).closest('tr');
		var name  = $row.data('name');
		var tid   = parseInt($row.data('term-id'), 10);
		var count = parseInt($row.find('.lk-count-badge').text(), 10) || 0;
		var msg   = '"' + name + '"' + ( count > 0 ? ' — ' + count + ' ' + i18n.deleteSuffix : '' );

		(async function(){
			var ok = window.learnkitUI ? await window.learnkitUI.confirm({
				title:   i18n.deleteLabel || 'Delete',
				message: msg,
				okLabel: i18n.deleteLabel || 'Delete',
				danger:  true,
			}) : true;
			if ( ! ok ) return;

			$.post(learnkitAdmin.ajaxUrl, {
				action   : 'learnkit_delete_term',
				nonce    : nonce,
				taxonomy : taxonomy,
				term_id  : tid,
			})
			.done(function(res){
				if (!res.success) { if ( window.learnkitUI ) window.learnkitUI.toast({ type: 'error', title: i18n.deleteError, message: res.data || '' }); return; }
				$row.fadeOut(200, function(){
					$(this).remove();
					$('.lk-tax-count strong').text($('#lk-terms-table tbody tr').length);
				});
				if (editingId === tid) resetForm();
				if ( window.learnkitUI ) window.learnkitUI.toast({ type: 'success', title: i18n.deleteLabel || 'Deleted' });
			})
			.fail(function(){ if ( window.learnkitUI ) window.learnkitUI.toast({ type: 'error', title: i18n.deleteError }); });
		})();
	});

	// ── Live search ────────────────────────────────────────────────────────
	$('#lk-term-search').on('input', function(){
		var q = $(this).val().toLowerCase();
		var visible = 0;
		$('#lk-terms-table tbody tr').each(function(){
			var show = !q || $(this).text().toLowerCase().indexOf(q) !== -1;
			$(this).toggle(show);
			if (show) visible++;
		});
		$('#lk-terms-empty-search').toggle(q.length > 0 && visible === 0);
	});

})(jQuery);
