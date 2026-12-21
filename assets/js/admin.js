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

	// Fenêtre de débit et de remboursement. Le montant envoyé (en centimes) est celui affiché.
	var dialog = document.getElementById('tsrp-money');
	if (dialog) {
		var $dialog = $(dialog);
		var opened = {};
		var money = function (cents) {
			return (cents / 100).toLocaleString('fr-FR', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) + '\u00a0' + opened.symbol;
		};
		var refresh = function () {
			var debit = opened.kind === 'debit';
			var raw = $.trim($('#tsrp-money-amount').val());
			var cents = Math.round(num(raw) * 100);
			var min = debit ? 50 : 1;
			var amountOk = cents >= min && cents <= opened.max;
			var reason = $('#tsrp-money-reason').val();
			var reasonOk = !debit || (reason !== '' && (reason !== 'autre' || $.trim($('#tsrp-money-detail').val()) !== ''));
			var left = opened.max - cents;
			var help;
			if (raw === '') {
				help = 'Au maximum ' + money(opened.max) + '.';
			} else if (!amountOk) {
				help = 'Le montant doit être compris entre ' + money(min) + ' et ' + money(opened.max) + '.';
			} else if (!debit) {
				help = left ? 'Remboursement partiel : ' + money(left) + ' resteront encaissés.' : 'Remboursement total.';
			} else if (!left) {
				help = 'Toute la caution sera débitée.';
			} else if (opened.hold) {
				help = 'Le reste (' + money(left) + ') sera libéré tout de suite : vous ne pourrez plus le débiter.';
			} else {
				help = 'Vous pourrez encore débiter ' + money(left) + ' plus tard.';
			}
			$('#tsrp-money-help').text(help).toggleClass('is-error', raw !== '' && !amountOk);
			$('#tsrp-money-amount').attr('aria-invalid', raw !== '' && !amountOk ? 'true' : 'false');
			$dialog.find('[name="cents"]').val(amountOk ? cents : '');
			$dialog.find('label[for="tsrp-money-detail"]').text(!debit ? 'Motif (optionnel)' : (reason === 'autre' ? 'Précisez le motif' : 'Précision (optionnel)'));
			$dialog.find('.tsrp-dialog-submit').text((debit ? 'Débiter' : 'Rembourser') + (amountOk ? ' ' + money(cents) : '')).prop('disabled', !(amountOk && reasonOk));
		};
		$(document).on('click', '.tsrp-money-btn', function () {
			opened = $(this).data();
			var debit = opened.kind === 'debit';
			dialog.querySelector('form').reset();
			$dialog.find('form').attr('action', opened.url);
			$('#tsrp-money-title').text(debit ? 'Débiter la caution' : 'Rembourser le client');
			$dialog.find('.tsrp-dialog-who').text(opened.who);
			$dialog.find('.tsrp-dialog-mode').toggleClass('is-live', !!opened.live).text(opened.live
				? (debit ? 'La carte du client sera vraiment débitée. Il sera prévenu par e-mail.' : 'Le client sera vraiment remboursé. Cette action est définitive.')
				: 'Mode test ou simulation : aucun argent réel.');
			$dialog.find('.tsrp-suffix').text(opened.symbol);
			$dialog.find('.tsrp-dialog-all').text('Tout : ' + money(opened.max));
			$dialog.find('.tsrp-dialog-reason').toggle(debit);
			$('#tsrp-money-reason').prop('disabled', !debit);
			$('#tsrp-money-detail').attr('placeholder', debit ? 'ex. 2 vases en verre' : 'ex. prestation réduite');
			$('#tsrp-money-amount').val('');
			refresh();
			dialog.showModal();
			$('#tsrp-money-amount').trigger('focus');
		});
		$dialog.on('input change', refresh);
		$dialog.on('click', '.tsrp-dialog-all', function () {
			$('#tsrp-money-amount').val((opened.max / 100).toFixed(2).replace('.', ','));
			refresh();
		});
		$dialog.on('click', '.tsrp-dialog-close', function () {
			dialog.close();
		});
		$dialog.on('submit', 'form', function (e) {
			var $submit = $dialog.find('.tsrp-dialog-submit');
			if ($submit.prop('disabled')) {
				e.preventDefault();
				return;
			}
			// Contre le double clic, et contre une fermeture qui ferait croire à une annulation.
			$submit.prop('disabled', true).text('En cours…');
			$dialog.find('.tsrp-dialog-close').prop('disabled', true);
			$dialog.on('cancel', function (ev) {
				ev.preventDefault();
			});
		});
		// Page restaurée par le bouton « Précédent » : la fenêtre ne doit pas rester bloquée.
		window.addEventListener('pageshow', function (ev) {
			if (ev.persisted) {
				window.location.reload();
			}
		});
	}

	// Aperçu des e-mails, avec les réglages affichés à l’écran (même non enregistrés).
	var previewRun = 0;
	var preview = function () {
		var $box = $('#tsrp-preview');
		var run = ++previewRun;
		var $status = $box.find('.tsrp-preview-status').text('Chargement de l’aperçu…');
		// Les clés Stripe ne servent pas à l’aperçu : elles ne sont pas envoyées.
		var data = $('.tsrp-settings-form').serializeArray().filter(function (f) {
			return f.name.indexOf('tsrp_options[') === 0 && !/_(secret|whsec)\]$/.test(f.name);
		});
		data.push(
			{ name: 'action', value: 'tsrp_preview' },
			{ name: '_ajax_nonce', value: $box.data('nonce') },
			{ name: 'email', value: $('#tsrp-preview-email').val() },
			{ name: 'lang', value: $('#tsrp-preview-lang').val() }
		);
		$.post(window.ajaxurl, data).done(function (res) {
			if (run !== previewRun) {
				return; // Un autre aperçu a été demandé entre-temps.
			}
			$box.find('.tsrp-preview-from').text(res.data.from);
			$box.find('.tsrp-preview-subject').text(res.data.subject);
			$box.find('.tsrp-preview-off').prop('hidden', !res.data.off);
			$box.find('iframe').attr('srcdoc', res.data.html.replace('<head>', '<head><base target="_blank">'));
			$status.text('');
		}).fail(function () {
			if (run === previewRun) {
				$status.text('L’aperçu n’a pas pu être chargé. Rechargez la page et réessayez.');
			}
		});
	};
	$('#tsrp-preview-email, #tsrp-preview-lang').on('change', preview);
	$('#tsrp-preview-width').on('change', function () {
		$('#tsrp-preview').toggleClass('is-mobile', $(this).val() === 'mobile');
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
			if (slug === 'apercu') {
				preview();
			}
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
