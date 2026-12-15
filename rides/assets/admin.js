/* Rides editor: repeaters (add, remove, move), Media Library pickers, and packing the form into
 * one JSON field on submit so large rides never hit the server's form field limit. */
(function ($) {
	'use strict';

	var seq = 0;

	function renumber($list) {
		$list.children('.rides-item').each(function (i) {
			$(this).children('.rides-pos').val(i);
		});
	}

	$(document).on('click', '.rides-add-row', function () {
		var $rep = $(this).closest('.rides-repeater');
		var tpl = $rep.children('template.rides-item-template')[0];
		var key = 'n' + Date.now().toString(36) + (seq++);
		var html = tpl.innerHTML.split('__i__').join(key);
		var $list = $rep.children('.rides-items');
		var $item = $(html);
		$list.append($item);
		renumber($list);
		$item.find('input[type=text], textarea').first().trigger('focus');
	});

	$(document).on('click', '.rides-remove', function () {
		var $item = $(this).closest('.rides-item');
		var $list = $item.parent();
		$item.children('.rides-del').val('1');
		$item.addClass('rides-removed').hide();
		$item.appendTo($list);
		renumber($list);
	});

	$(document).on('click', '.rides-up, .rides-down', function () {
		var $item = $(this).closest('.rides-item');
		var $list = $item.parent();
		if ($(this).hasClass('rides-up')) {
			$item.prev('.rides-item:not(.rides-removed)').before($item);
		} else {
			$item.next('.rides-item:not(.rides-removed)').after($item);
		}
		renumber($list);
	});

	$(document).on('click', '.rides-media-pick', function (e) {
		e.preventDefault();
		var $wrap = $(this).closest('.rides-media');
		var frame = wp.media({ title: 'Choose an image', button: { text: 'Use this image' }, library: { type: 'image' }, multiple: false });
		frame.on('select', function () {
			var att = frame.state().get('selection').first().toJSON();
			if (!att || !window.ridesMediaUrl.safeMediaUrl(att.url)) {
				return;
			}
			// The change handler below draws the preview.
			$wrap.find('.rides-media-url').val(att.url).trigger('change');
		});
		frame.open();
	});

	$(document).on('change', '.rides-media-url', function () {
		var url = window.ridesMediaUrl.safeMediaUrl($(this).val());
		var $prev = $(this).closest('.rides-media').find('.rides-media-preview').empty();
		if (url) {
			var img = document.createElement('img');
			img.alt = '';
			img.src = url;
			$prev.append(img);
		}
	});

	// Pack rides[...] fields into one nested object, the same shape PHP builds from the fields.
	function pack(form) {
		var out = {};
		$(form).find('input, textarea, select').each(function () {
			var name = this.name || '';
			if (name.indexOf('rides[') !== 0 || this.disabled) {
				return;
			}
			if (this.type === 'checkbox' && !this.checked) {
				return;
			}
			if ($(this).closest('template').length) {
				return;
			}
			var parts = name.slice(6).split('][');
			parts[parts.length - 1] = parts[parts.length - 1].replace(/\]$/, '');
			var node = out;
			for (var i = 0; i < parts.length - 1; i++) {
				if (typeof node[parts[i]] !== 'object' || node[parts[i]] === null) {
					node[parts[i]] = {};
				}
				node = node[parts[i]];
			}
			node[parts[parts.length - 1]] = $(this).val();
		});
		return out;
	}

	$(document).on('submit', '#rides-edit-form', function () {
		var data = pack(this);
		$(this).find('input[name=rides_json]').val(JSON.stringify(data));
		$(this).find('[name^="rides["]').prop('disabled', true);
	});
	// Re-enable after back/forward cache restores the page.
	$(window).on('pageshow', function () {
		$('#rides-edit-form [name^="rides["]').prop('disabled', false);
	});
}(jQuery));
