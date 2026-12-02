<?php

namespace PDFPro\Admin;

if ( ! defined( 'ABSPATH' ) ) { exit; }

if ( ! class_exists( 'PDFPro\Admin\Deal' ) ) {
	/**
	 * Deal class
	 * Holds the current sale and adds its page under the PDF Poster menu while the sale runs.
	 *
	 * @package PDFPro\Admin
	 */
	class Deal {
		/** Admin page slug. Must contain 'pdf-poster' so PDFP_AdminLoader::adminEnqueueScripts() loads the dashboard script. */
		const SLUG = 'pdf-poster-deal';

		/** Parent menu of the sale page. */
		const PARENT = 'edit.php?post_type=pdfposter';

		/** Last second of the sale. */
		const END = '2026-12-07 23:59:59 UTC';

		/** Discount percentage. */
		const DISCOUNT = 45;

		/**
		 * Bigger discount for lifetime plans, for the "up to" version of the sale; 0 turns it off.
		 * Set it to 60 and the sale reads "Up to 60%": lifetime plans get 60% off, yearly and monthly keep DISCOUNT.
		 */
		const UP_TO = 0;

		/** Coupon passed to the checkout. */
		const COUPON = 'BFCM2026';

		/** Registers the menu after the plugin's other submenus. */
		public function __construct() {
			add_action('admin_menu', [$this, 'adminMenu'], 20);
		}

		/** Unix timestamp of the end of the sale. */
		public static function endTime() {
			return (int) strtotime(self::END);
		}

		/** Whether the sale should be shown: it has not ended and the site is not on Pro. */
		public static function isActive() {
			if (time() > self::endTime()) {
				return false;
			}

			return ! (function_exists('pdfp_fs') && pdfp_fs()->can_use_premium_code());
		}

		/** Whether the "up to" version of the sale is on. */
		public static function isUpTo() {
			return self::UP_TO > self::DISCOUNT;
		}

		/** The discount as it reads inside a sentence: "45%" or "up to 60%". */
		public static function offText() {
			return self::isUpTo()
				/* translators: %d: Lifetime discount percentage. */
				? sprintf(__('up to %d%%', 'pdf-poster'), self::UP_TO)
				/* translators: %d: Discount percentage. */
				: sprintf(__('%d%%', 'pdf-poster'), self::DISCOUNT);
		}

		/** Address of the sale page: edit.php?post_type=pdfposter&page=pdf-poster-deal */
		public static function url() {
			$base = false === strpos(self::PARENT, '.php') ? 'admin.php' : self::PARENT;

			return add_query_arg('page', self::SLUG, admin_url($base));
		}

		/** Adds the sale submenu page. */
		public function adminMenu() {
			if (! self::isActive()) {
				return;
			}

			$badge = self::isUpTo()
				/* translators: %d: Lifetime discount percentage. */
				? sprintf(__('UP TO %d%%', 'pdf-poster'), self::UP_TO)
				/* translators: %d: Discount percentage. */
				: sprintf(__('%d%% OFF', 'pdf-poster'), self::DISCOUNT);

			add_submenu_page(
				self::PARENT,
				__('Black Friday Deal', 'pdf-poster'),
				esc_html__('Black Friday', 'pdf-poster') . ' <span style="display:inline-block;margin-left:2px;padding:0 5px;border-radius:9px;background:#7047eb;color:#fff;font-size:9px;font-weight:700;line-height:17px;vertical-align:1px;">' . esc_html($badge) . '</span>',
				'manage_options',
				self::SLUG,
				[$this, 'renderPage']
			);
		}

		/** Renders the container for the sale page React app. */
		public function renderPage() {
			$info = [
				'version'      => PDFPRO_VER,
				'endTime'      => self::endTime() * 1000,
				'discount'     => self::DISCOUNT,
				'upTo'         => self::isUpTo() ? self::UP_TO : 0,
				'coupon'       => self::COUPON,
				'dashboardUrl' => admin_url('edit.php?post_type=pdfposter&page=pdf-poster#/welcome'),
			];
			?>
			<div id='pdfpDeal' data-info='<?php echo esc_attr(wp_json_encode($info)); ?>'></div>
			<?php
		}
	}
	new Deal();
}
