/**
 * LearnKit — Settings page: sub-navigation, AJAX save, color pickers.
 */
/* global learnkitSettings */
(function(){
'use strict';

// ── Subnav accordion ──────────────────────────────────────────────────────────
document.querySelectorAll('[data-toggle]').forEach(function(btn){
	btn.addEventListener('click', function(){
		var id     = btn.getAttribute('data-toggle');
		var panel  = document.getElementById(id);
		var isOpen = panel.classList.contains('open');
		// Close all
		document.querySelectorAll('.lks-subnav').forEach(function(p){ p.classList.remove('open'); });
		document.querySelectorAll('.lks-nav-item').forEach(function(b){ b.classList.remove('open'); });
		if (!isOpen) {
			panel.classList.add('open');
			btn.classList.add('open');
		}
	});
});

// ── Save ──────────────────────────────────────────────────────────────────────
var saveBtn  = document.getElementById('lk-settings-save-btn');
var form     = document.getElementById('lk-settings-form');
var toast    = document.getElementById('lk-settings-toast');
var toastMsg = document.getElementById('lk-toast-msg');
var timer;

function showToast(msg, err){
	clearTimeout(timer);
	toastMsg.textContent = msg;
	toast.classList.toggle('error', !!err);
	toast.classList.add('show');
	timer = setTimeout(function(){ toast.classList.remove('show'); }, 3200);
}

if(saveBtn && form){
	saveBtn.addEventListener('click', function(){
		var orig   = saveBtn.textContent;
		var saveOk = false;
		saveBtn.disabled = true;
		saveBtn.textContent = learnkitSettings.i18n.saving;
		var fd = new FormData(form);
		fd.append('action', 'learnkit_save_settings');
		fetch(learnkitSettings.ajaxUrl, { method:'POST', body:fd })
			.then(function(r){ return r.json(); })
			.then(function(res){
				if(res.success){
					showToast(learnkitSettings.i18n.settingsSaved);
					saveOk = true;
					// Reload when saving the Payments > Engine section, so the sidebar
					// re-evaluates visibility of Offline/WooCommerce sub-tabs.
					if ( learnkitSettings.section === 'payments' && learnkitSettings.sub === 'engine' ) {
						setTimeout(function(){ window.location.reload(); }, 400);
					}
				} else {
					showToast(res.data || learnkitSettings.i18n.saveFailed, true);
				}
			})
			.catch(function(){
				showToast(learnkitSettings.i18n.networkError, true);
			})
			.finally(function(){
				// Restore text + state first, then notify dirty tracker.
				// Dispatching lk:saved last ensures the dirty tracker re-dims the button
				// AFTER .finally() has finished (avoids the tracker being overridden).
				saveBtn.disabled    = false;
				saveBtn.textContent = orig;
				if ( saveOk ) {
					saveBtn.dispatchEvent( new CustomEvent('learnkit:saved') );
				}
			});
	});
}

// ── Color pickers ─────────────────────────────────────────────────────────────
document.querySelectorAll('.lk-color-swatch').forEach(function(swatch){
	var input = document.getElementById(swatch.dataset.target);
	if(!input) return;
	swatch.style.background = input.value;
	var picker = document.createElement('input');
	picker.type = 'color';
	picker.value = input.value;
	picker.style.cssText = 'position:absolute;opacity:0;pointer-events:none;width:0;height:0;';
	swatch.parentNode.insertBefore(picker, swatch.nextSibling);
	swatch.addEventListener('click', function(){ picker.click(); });
	picker.addEventListener('input', function(){ swatch.style.background = picker.value; input.value = picker.value; });
	input.addEventListener('change', function(){ swatch.style.background = input.value; picker.value = input.value; });
});

// ── Reset color ───────────────────────────────────────────────────────────────
document.querySelectorAll('.lk-color-reset').forEach(function(btn){
	btn.addEventListener('click', function(){
		var id     = btn.dataset.target;
		var input  = document.getElementById(id);
		var swatch = document.querySelector('.lk-color-swatch[data-target="'+id+'"]');
		var def    = btn.dataset.default;
		if(input)  input.value = def;
		if(swatch) swatch.style.background = def;
	});
});

})();
