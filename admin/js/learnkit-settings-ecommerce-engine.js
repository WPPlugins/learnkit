/**
 * LearnKit — Payment settings: e-commerce engine switch.
 */
document.querySelectorAll('input[name="learnkit_ecommerce_engine"]').forEach(function(radio){
	radio.addEventListener('change', function(){
		document.querySelectorAll('input[name="learnkit_ecommerce_engine"]').forEach(function(r){
			var slider = r.nextElementSibling;
			if (slider) slider.style.background = r.checked ? '#6c5ce7' : '';
		});
		document.getElementById('lk-native-gateways').style.display = (this.value === 'native') ? '' : 'none';
	});
});
