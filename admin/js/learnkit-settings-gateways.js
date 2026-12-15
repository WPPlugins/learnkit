/**
 * LearnKit — Payment settings: expand / collapse gateway cards.
 */
// Toggle chevron on header click
document.querySelectorAll('.lk-gateway-header').forEach(function(header){
	header.addEventListener('click', function(){
		var targetId = this.dataset.target;
		var panel    = document.getElementById(targetId);
		var chevron  = this.querySelector('.lk-gw-chevron');
		if (!panel) return;
		var open = panel.style.display !== 'none';
		panel.style.display = open ? 'none' : '';
		if (chevron) chevron.textContent = open ? '▼' : '▲';
	});
});
