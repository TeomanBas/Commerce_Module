CKEDITOR.plugins.add('commercemedia', {
	lang: 'en,fr,tr',
	init: function(editor) {
		editor.addCommand('CommerceMedia', {
			exec: function(editor) {
				$('#modal-image').remove();

				$.ajax({
					url: 'index.php?route=common/filemanager&user_token=' + getURLVar('user_token') + '&ckeditor=' + editor.name,
					dataType: 'html',
					success: function(html) {
						$('body').append(html);

						$('#modal-image').modal('show');
					}
				});
			}
		});

		editor.ui.addButton('CommerceMedia', {
			label: editor.lang.commercemedia.title,
			command: 'CommerceMedia',
			icon: this.path + 'images/icon.png'
		});
	}
});
