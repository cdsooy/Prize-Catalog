<?php
if (!defined('ABSPATH')) exit;

/**
 * Admin: Prize Catalog Suite Settings
 *
 * Configures brand options used by packing slips:
 * - psc_brand_logo_id
 * - psc_brand_address
 * - psc_brand_note
 */
class PSC_Settings {

	public function __construct() {
		add_action('admin_menu', [$this, 'register_menu']);
		add_action('admin_init', [$this, 'register_settings']);
		add_action('admin_enqueue_scripts', [$this, 'enqueue_media']);
	}

	/**
	 * Add submenu under the existing Redemption Codes top-level menu.
	 */
	public function register_menu() {
		add_submenu_page(
			'psc-codes',
			__('Prize Catalog Settings', 'prize-catalog-suite'),
			__('Settings', 'prize-catalog-suite'),
			'manage_options',
			'psc-settings',
			[$this, 'render_settings_page']
		);
	}

	/**
	 * Register options so the Settings API can save them.
	 */
	public function register_settings() {
		register_setting('psc_settings_group', 'psc_brand_logo_id', [
			'type'              => 'integer',
			'sanitize_callback' => 'absint',
			'default'           => 0,
		]);

		register_setting('psc_settings_group', 'psc_brand_address', [
			'type'              => 'string',
			'sanitize_callback' => 'wp_kses_post',
			'default'           => '',
		]);

		register_setting('psc_settings_group', 'psc_brand_note', [
			'type'              => 'string',
			'sanitize_callback' => 'wp_kses_post',
			'default'           => '',
		]);
	}

	/**
	 * Load WordPress media scripts only on our settings page.
	 */
	public function enqueue_media($hook) {
		if ($hook === 'psc-codes_page_psc-settings') {
			wp_enqueue_media();
		}
	}

	/**
	 * Render the settings form.
	 */
	public function render_settings_page() {
		if (!current_user_can('manage_options')) {
			wp_die(__('Insufficient permissions', 'prize-catalog-suite'));
		}

		$logo_id = (int) get_option('psc_brand_logo_id', 0);
		?>
		<div class="wrap">
			<h1><?php echo esc_html__('Prize Catalog Settings', 'prize-catalog-suite'); ?></h1>

			<form method="post" action="options.php">
				<?php
				settings_fields('psc_settings_group');
				do_settings_sections('psc_settings_group');
				?>

				<table class="form-table">

					<!-- Brand Logo -->
					<tr>
						<th scope="row">
							<label for="psc_brand_logo_id"><?php esc_html_e('Brand Logo', 'prize-catalog-suite'); ?></label>
						</th>
						<td>
							<div id="psc-logo-preview" style="margin-bottom:10px;min-height:40px;">
								<?php
								if ($logo_id) {
									echo wp_get_attachment_image($logo_id, 'medium', false, ['style' => 'max-height:80px;width:auto;']);
								}
								?>
							</div>
							<input type="hidden" id="psc_brand_logo_id" name="psc_brand_logo_id" value="<?php echo esc_attr($logo_id); ?>" />
							<button type="button" class="button" id="psc-upload-logo">
								<?php esc_html_e('Select Logo', 'prize-catalog-suite'); ?>
							</button>
							<button type="button" class="button" id="psc-remove-logo" style="<?php echo $logo_id ? '' : 'display:none;'; ?>">
								<?php esc_html_e('Remove Logo', 'prize-catalog-suite'); ?>
							</button>
							<p class="description">
								<?php esc_html_e('Displayed at the top of printable packing slips.', 'prize-catalog-suite'); ?>
							</p>
						</td>
					</tr>

					<!-- Return Address -->
					<tr>
						<th scope="row">
							<label for="psc_brand_address"><?php esc_html_e('Return Address', 'prize-catalog-suite'); ?></label>
						</th>
						<td>
							<textarea name="psc_brand_address" id="psc_brand_address" rows="4" class="large-text"><?php echo esc_textarea(get_option('psc_brand_address', '')); ?></textarea>
							<p class="description">
								<?php esc_html_e('Appears below the logo on packing slips. HTML allowed.', 'prize-catalog-suite'); ?>
							</p>
						</td>
					</tr>

					<!-- Packing Slip Footer Note -->
					<tr>
						<th scope="row">
							<label for="psc_brand_note"><?php esc_html_e('Packing Slip Note', 'prize-catalog-suite'); ?></label>
						</th>
						<td>
							<textarea name="psc_brand_note" id="psc_brand_note" rows="4" class="large-text"><?php echo esc_textarea(get_option('psc_brand_note', '')); ?></textarea>
							<p class="description">
								<?php esc_html_e('Footer text on packing slips. HTML allowed.', 'prize-catalog-suite'); ?>
							</p>
						</td>
					</tr>

				</table>

				<?php submit_button(); ?>
			</form>
		</div>

		<script>
		(function($){
			var frame;

			$('#psc-upload-logo').on('click', function(e){
				e.preventDefault();

				if (frame) {
					frame.open();
					return;
				}

				frame = wp.media({
					title: '<?php echo esc_js(__('Select Logo', 'prize-catalog-suite')); ?>',
					button: { text: '<?php echo esc_js(__('Use this image', 'prize-catalog-suite')); ?>' },
					library: { type: 'image' },
					multiple: false
				});

				frame.on('select', function(){
					var attachment = frame.state().get('selection').first().toJSON();
					$('#psc_brand_logo_id').val(attachment.id);
					$('#psc-logo-preview').html(
						$('<img>', { src: attachment.url, style: 'max-height:80px;width:auto;' })
					);
					$('#psc-remove-logo').show();
				});

				frame.open();
			});

			$('#psc-remove-logo').on('click', function(e){
				e.preventDefault();
				$('#psc_brand_logo_id').val(0);
				$('#psc-logo-preview').empty();
				$(this).hide();
			});
		})(jQuery);
		</script>
		<?php
	}
}