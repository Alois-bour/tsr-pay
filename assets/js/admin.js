/* Paiements Stripe : administration */
jQuery(function ($) {
	// Sélecteurs de couleur.
	if ($.fn.wpColorPicker) {
		$('.tsrp-color').wpColorPicker();
	}

	// Médiathèque (logos).
	$('.tsrp-media-btn').on('click', function (e) {
		e.preventDefault();
		if (!window.wp || !wp.media) {
			return;
		}
		var target = $($(this).data('target'));
		var frame = wp.media({
			title: 'Choisir une image',
			multiple: false,
			library: { type: 'image' }
		});
		frame.on('select', function () {
			var attachment = frame.state().get('selection').first().toJSON();
			target.val(attachment.url).trigger('change');
		});
		frame.open();
	});

	// Copier dans le presse-papiers.
	$('.tsrp-copy').on('click', function (e) {
		e.preventDefault();
		var button = $(this);
		var field = $(button.data('target'));
		var text = field.val();
		var done = function () {
			var old = button.text();
			button.text('Copié !');
			setTimeout(function () {
				button.text(old);
			}, 1500);
		};
		field.trigger('select');
		if (navigator.clipboard && navigator.clipboard.writeText) {
			navigator.clipboard.writeText(text).then(done);
		} else {
			document.execCommand('copy');
			done();
		}
	});

	// Confirmation avant une action sensible (remboursement, annulation).
	$(document).on('click', '[data-confirm]', function (e) {
		if (!window.confirm($(this).data('confirm'))) {
			e.preventDefault();
		}
	});

	// Montant à débiter sur une caution.
	$(document).on('click', '[data-prompt-amount]', function (e) {
		e.preventDefault();
		var link = $(this);
		var value = window.prompt(link.data('prompt-amount'), link.data('max'));
		if (value === null || $.trim(value) === '') {
			return;
		}
		var template = link.data('confirm-amount') || 'Confirmer %s ?';
		if (!window.confirm(String(template).replace('%s', value))) {
			return;
		}
		window.location.href = link.attr('href') + '&amount=' + encodeURIComponent(value);
	});

	// Onglets de la page de réglages (le dernier onglet ouvert est conservé après l’enregistrement).
	var $tabs = $('.tsrp-tabs .nav-tab');
	if ($tabs.length) {
		var showTab = function (slug) {
			if (!$tabs.filter('[data-tab="' + slug + '"]').length) {
				slug = $tabs.first().data('tab');
			}
			$tabs.removeClass('nav-tab-active').removeAttr('aria-current');
			$tabs.filter('[data-tab="' + slug + '"]').addClass('nav-tab-active').attr('aria-current', 'page');
			$('.tsrp-box[data-tab]').each(function () {
				$(this).toggle($(this).data('tab') === slug);
			});
			$('.tsrp-savebar').toggle(slug !== 'outils');
			try {
				window.sessionStorage.setItem('tsrpTab', slug);
			} catch (err) {}
		};
		$tabs.on('click', function (e) {
			e.preventDefault();
			var slug = $(this).data('tab');
			showTab(slug);
			if (window.history && window.history.replaceState) {
				window.history.replaceState(null, '', '#' + slug);
			}
		});
		var initial = window.location.hash.replace('#', '');
		if (!initial) {
			try {
				initial = window.sessionStorage.getItem('tsrpTab') || '';
			} catch (err) {}
		}
		showTab(initial);
	}

	// Formulaire de demande : champs selon le type (acompte / caution).
	var $type = $('#tsrp_type');
	if ($type.length) {
		var $amount = $('#tsrp_amount');
		var toggle = function () {
			var type = $type.val();
			var isCaution = type === 'caution';
			$('.tsrp-only-caution').toggle(isCaution);
			$('.tsrp-only-acompte').toggle(type === 'acompte');
			$('.tsrp-only-total').toggle(!isCaution);
			if (isCaution && !$amount.val() && $amount.data('caution-default')) {
				$amount.val($amount.data('caution-default'));
			}
		};
		// Même lecture que TSRP_Payments::parse_amount() côté serveur.
		var num = function (v) {
			var s = String(v || '').replace(/[^0-9,.]/g, '');
			var lc = s.lastIndexOf(','), ld = s.lastIndexOf('.');
			if (lc > -1 && ld > -1) {
				var dec = Math.max(lc, ld);
				s = s.slice(0, dec).replace(/[,.]/g, '') + '.' + s.slice(dec + 1);
			} else if (lc > -1 || ld > -1) {
				var sep = lc > -1 ? ',' : '.';
				var parts = s.split(sep);
				s = (parts.length > 2 || (sep === '.' && parts[1].length === 3)) ? parts.join('') : parts[0] + '.' + parts[1];
			}
			return parseFloat(s) || 0;
		};
		var compute = function () {
			var total = num($('#tsrp_total').val());
			var pct = num($('#tsrp_pct').val());
			if (total > 0 && pct > 0 && $type.val() === 'acompte') {
				$amount.val((Math.round(total * pct) / 100).toFixed(2).replace('.', ','));
			}
		};
		$type.on('change', toggle);
		$('#tsrp_total, #tsrp_pct').on('input', compute);
		toggle();
	}
});
