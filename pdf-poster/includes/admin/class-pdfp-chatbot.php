<?php

namespace PDFPro\Admin;

if (!defined('ABSPATH')) exit;

if (!class_exists('PDFPro\Admin\PDFP_Chatbot')) {
    class PDFP_Chatbot {

        public function register() {
            add_action('admin_enqueue_scripts', [$this, 'enqueue'], 20);
            add_action('admin_footer', [$this, 'render_html']);
        }

        /** Whether the current admin screen belongs to PDF Poster. */
        private function is_pdfp_screen() {
            $screen = get_current_screen();
            if (!$screen) return false;

            if (!empty($screen->post_type) && $screen->post_type === 'pdfposter') {
                return true;
            }

            return strpos($screen->id, 'pdfposter') !== false
                || strpos($screen->id, 'pdf-poster') !== false;
        }

        public function enqueue($hook) {
            if (!$this->is_pdfp_screen()) {
                return;
            }

            wp_enqueue_script(
                'pdfp-fuse',
                PDFPRO_PLUGIN_DIR . 'assets/admin/js/fuse.min.js',
                [],
                '7.0.0',
                true
            );

            wp_enqueue_script(
                'pdfp-chatbot',
                PDFPRO_PLUGIN_DIR . 'assets/admin/js/pdfp-chatbot.js',
                ['pdfp-fuse'],
                PDFPRO_VER,
                true
            );

            wp_enqueue_style(
                'pdfp-chatbot-style',
                PDFPRO_PLUGIN_DIR . 'assets/admin/css/pdfp-chatbot.css',
                [],
                PDFPRO_VER
            );

            wp_localize_script('pdfp-chatbot', 'pdfpChatbot', [
                'pluginName'  => 'PDF Poster',
                'version'     => PDFPRO_VER,
                'docsUrl'     => 'https://bplugins.com/docs/pdf-poster/',
                'pricingUrl'  => 'https://bplugins.com/products/pdf-poster/pricing',
                'productUrl'  => 'https://bplugins.com/products/pdf-poster/',
                'supportUrl'  => 'https://bplugins.com/support/',
                'demoUrl'     => 'https://pdfposter.com/demos/#ppd-gallery',
                'suggestions' => $this->get_suggestions(),
                'kb'          => $this->get_knowledge_base(),
                'i18n'        => [
                    'greeting'   => __('Hi! 👋 I\'m your <strong>PDF Poster</strong> assistant.<br>Ask me anything about the plugin.', 'pdf-poster'),
                    'notFound'   => sprintf(
                        /* translators: 1: documentation URL, 2: WordPress.org support forum URL. */
                        __('Sorry, I couldn\'t find a clear answer for that. Please check the <a href="%1$s" target="_blank">full documentation</a> or visit the <a href="%2$s" target="_blank">support forum</a>.', 'pdf-poster'),
                        esc_url('https://bplugins.com/docs/pdf-poster/'),
                        esc_url('https://wordpress.org/support/plugin/pdf-poster/')
                    ),
                    'proNote'    => __('💎 This is a <strong>Pro</strong> feature.', 'pdf-poster'),
                    'proLink'    => __('Upgrade to PDF Poster Pro →', 'pdf-poster'),
                    'helpful'    => __('Was this helpful?', 'pdf-poster'),
                    'yes'        => __('Yes', 'pdf-poster'),
                    'no'         => __('No', 'pdf-poster'),
                    'thanks'     => __('Thanks! 😊', 'pdf-poster'),
                    'thanksNo'   => __('Thanks. We\'ll improve this answer.', 'pdf-poster'),
                ],
            ]);
        }

        public function render_html() {
            if (!$this->is_pdfp_screen()) {
                return;
            }
            ?>
            <div id="pdfp-chatbot-wrapper">
                <div id="pdfp-chatbot-window">
                    <div id="pdfp-chatbot-header">
                        <div id="pdfp-chatbot-header-info"> 
                            <div>
                                <div id="pdfp-chatbot-title"><?php esc_html_e('PDF Poster Assistant', 'pdf-poster'); ?></div>
                                <div id="pdfp-chatbot-subtitle"><?php esc_html_e('Ask me anything about the plugin', 'pdf-poster'); ?></div>
                            </div>
                        </div>
                        <button type="button" id="pdfp-chatbot-close" title="<?php esc_attr_e('Close', 'pdf-poster'); ?>">✕</button>
                    </div>
                    <div id="pdfp-chatbot-messages"></div>
                    <div id="pdfp-chatbot-suggestions"></div>
                    <div id="pdfp-chatbot-input-area">
                        <input
                            type="text"
                            id="pdfp-chatbot-input"
                            placeholder="<?php esc_attr_e('Type your question…', 'pdf-poster'); ?>"
                            autocomplete="off"
                        />
                        <button type="button" id="pdfp-chatbot-send" title="<?php esc_attr_e('Send', 'pdf-poster'); ?>">
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="22" y1="2" x2="11" y2="13"/><polygon points="22 2 15 22 11 13 2 9 22 2"/></svg>
                        </button>
                    </div>
                </div>
                <button type="button" id="pdfp-chatbot-toggle" title="<?php esc_attr_e('PDF Poster Help', 'pdf-poster'); ?>">
                    <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/></svg>
                </button>
            </div>
            <?php
        }

        private function get_suggestions() {
            return [
                __('What is PDF Poster?', 'pdf-poster'),
                __('How do I embed a PDF?', 'pdf-poster'),
                __('What shortcode do I use?', 'pdf-poster'),
                __('What are the Pro features?', 'pdf-poster'),
                __('Does it work on mobile?', 'pdf-poster'),
                __('What is FlipBook mode?', 'pdf-poster'),
            ];
        }

        /**
         * Answers for the help assistant.
         *
         * Free and Pro follow the readme's "Free Features" and "Pro Features" lists. An entry with
         * 'pro' => true gets an upgrade link from the script, so only Pro-only features carry it.
         * 'tags' are English search keywords for the fuzzy matcher, not text shown to anyone.
         */
        private function get_knowledge_base() {
            return [

                [
                    'q'    => __('What is PDF Poster?', 'pdf-poster'),
                    'tags' => 'what is about overview plugin purpose use case pdf embedder viewer tell me explain describe intro introduction details information',
                    'a'    => __('<strong>PDF Poster</strong> is a WordPress plugin by bPlugins for embedding and displaying PDF files on your site in a clean, responsive viewer. You can embed PDFs in posts, pages, widgets or templates with a Gutenberg block or a shortcode. It suits brochures, eBooks, portfolios, reports, manuals, menus and business documents.', 'pdf-poster'),
                ],
                [
                    'q'    => __('What can I use PDF Poster for?', 'pdf-poster'),
                    'tags' => 'use case usecase scenario when why brochure ebook portfolio report manual menu document',
                    'a'    => __('Common uses: sharing <strong>brochures, eBooks, business reports, portfolios, restaurant menus, manuals, catalogues and forms</strong>. The responsive viewer works on desktop, tablet and mobile, with download, print, full-screen and filename display options built in.', 'pdf-poster'),
                ],
                [
                    'q'    => __('What features does the free version include?', 'pdf-poster'),
                    'tags' => 'free features included list what do i get version chatbot',
                    'a'    => __('The <strong>free</strong> version includes three viewers (<strong>Default PDF.js, FlipBook and Slider</strong>), FlipBook from images, the popup (lightbox) viewer, two Gutenberg blocks, the <code>[pdf_embed]</code> and <code>[pdf id]</code> shortcodes, separate width and height for desktop, tablet and mobile, print, download and full-screen buttons, social sharing, light/dark themes, RTL, annotation mode, opening PDF links in a new tab, text watermarks, automatic cover thumbnails, today\'s views and downloads, custom CSS, presets, 113 templates, the Google Doc Viewer fallback and this help assistant. Unlimited PDFs, no watermark on your pages.', 'pdf-poster'),
                ],

                [
                    'q'    => __('How do I install PDF Poster?', 'pdf-poster'),
                    'tags' => 'install setup activate plugin add new',
                    'a'    => __('Go to <strong>WordPress Dashboard → Plugins → Add New</strong> → search for <em>PDF Poster</em> → click <strong>Install Now</strong> → then <strong>Activate</strong>.', 'pdf-poster'),
                ],
                [
                    'q'    => __('How do I activate the plugin?', 'pdf-poster'),
                    'tags' => 'activate enable turn on plugin',
                    'a'    => __('After installing, go to <strong>Plugins → Installed Plugins</strong> → find PDF Poster → click <strong>Activate</strong>. A new <strong>PDF Poster</strong> menu appears in the left admin sidebar.', 'pdf-poster'),
                ],
                [
                    'q'    => __('How do I update PDF Poster?', 'pdf-poster'),
                    'tags' => 'update upgrade new version plugin',
                    'a'    => __('Go to <strong>Dashboard → Updates</strong>, or <strong>Plugins → Installed Plugins</strong>. If a new version is available it will show an update notice — click <strong>Update Now</strong>.', 'pdf-poster'),
                ],

                [
                    'q'    => __('How do I add or upload a PDF?', 'pdf-poster'),
                    'tags' => 'upload add pdf file media library new create source',
                    'a'    => __('Go to <strong>PDF Poster → Add New PDF</strong>, then in the <strong>PDF Poster Configuration → General</strong> tab use the <strong>PDF Source</strong> field to upload a PDF or pick one from your Media Library. Give it a title and click <strong>Publish</strong>.', 'pdf-poster'),
                ],
                [
                    'q'    => __('How do I embed a PDF? (overview)', 'pdf-poster'),
                    'tags' => 'embed display show pdf how methods ways add to page',
                    'a'    => __('Three ways: (1) <strong>Gutenberg block</strong> — add the <em>PDF Poster</em> block to any page; (2) <strong>Shortcode</strong> — create a PDF Poster post and paste its <code>[pdf id="123"]</code> shortcode; (3) <strong>Quick Embedder</strong> — under <strong>PDF Poster → Settings → Quick Embedder</strong> use <code>[pdf_embed url="your_file_url"]</code> for a direct URL.', 'pdf-poster'),
                ],
                [
                    'q'    => __('How do I add a PDF from an external URL?', 'pdf-poster'),
                    'tags' => 'external url link remote pdf http quick embedder',
                    'a'    => __('Use the Quick Embedder shortcode: <code>[pdf_embed url="https://example.com/file.pdf"]</code>. The hosting server must allow cross-origin access (CORS), otherwise the PDF will fail to load.', 'pdf-poster'),
                ],
                [
                    'q'    => __('What file types does PDF Poster support?', 'pdf-poster'),
                    'tags' => 'file type format supported pdf only word image',
                    'a'    => __('PDF Poster supports <strong>PDF files only</strong> (.pdf). It does not display Word documents, images or other file types directly.', 'pdf-poster'),
                ],

                [
                    'q'    => __('What shortcode do I use to embed a PDF?', 'pdf-poster'),
                    'tags' => 'shortcode embed insert pdf page post which tag',
                    'a'    => __('For a PDF Poster post, use <code>[pdf id="123"]</code> — replace <code>123</code> with the post ID. For a direct file URL (Quick Embedder), use <code>[pdf_embed url="your_file_url"]</code>.', 'pdf-poster'),
                ],
                [
                    'q'    => __('The shortcode is not working', 'pdf-poster'),
                    'tags' => 'shortcode broken not working error blank invalid id',
                    'a'    => __('Check: (1) the format is <code>[pdf id="POST_ID"]</code> with the real post ID, (2) the PDF Poster post exists and is published, (3) the plugin is activated, (4) the PDF source is valid and accessible. An "Invalid PDF Poster ID" message means the ID is wrong.', 'pdf-poster'),
                ],
                [
                    'q'    => __('How do I find the post ID for the shortcode?', 'pdf-poster'),
                    'tags' => 'post id shortcode find number where',
                    'a'    => __('Go to <strong>PDF Poster → All PDF Posters</strong> and hover over a post title — the ID appears in the URL (e.g. <code>post=123</code>). The shortcode is also shown directly in the post editor.', 'pdf-poster'),
                ],
                [
                    'q'    => __('What is the Quick Embedder?', 'pdf-poster'),
                    'tags' => 'quick embedder settings shortcode generate url pdf_embed',
                    'a'    => __('Quick Embedder is under <strong>PDF Poster → Settings → Quick Embedder</strong>. It lets you embed a PDF by URL without creating a full post, using <code>[pdf_embed url="your_file_url"]</code>. You can set the default viewer height, width, filename display and download button there.', 'pdf-poster'),
                ],

                [
                    'q'    => __('How do I embed a PDF using the Gutenberg block?', 'pdf-poster'),
                    'tags' => 'gutenberg block editor insert pdf layout elements slash command',
                    'a'    => __('In the block editor click the <strong>+</strong> button (or type <code>/pdf</code>) → find <strong>PDF Poster</strong> under the <em>Layout Elements</em> category → insert it → choose your PDF from the Media Library and configure options in the block inspector on the right.', 'pdf-poster'),
                ],
                [
                    'q'    => __('The PDF Poster block is not showing in Gutenberg', 'pdf-poster'),
                    'tags' => 'block not found gutenberg missing block editor not appearing',
                    'a'    => __('Make sure the plugin is active and that <strong>Gutenberg Integration</strong> is enabled under <strong>PDF Poster → Settings → Shortcode</strong>. Try searching "PDF" or typing <code>/pdf</code> in the inserter. If it is still missing, deactivate and reactivate the plugin to refresh block registration.', 'pdf-poster'),
                ],

                [
                    'q'    => __('How do I change the PDF width or height?', 'pdf-poster'),
                    'tags' => 'width height size dimensions change resize responsive',
                    'a'    => __('Open the PDF Poster post → <strong>General</strong> tab. Set <strong>Width</strong> and <strong>Height</strong> in px or %. There are separate fields for <strong>Desktop, Tablet and Mobile</strong>, so the viewer is fully responsive.', 'pdf-poster'),
                ],
                [
                    'q'    => __('Does PDF Poster work on mobile / is it responsive?', 'pdf-poster'),
                    'tags' => 'responsive mobile tablet phone fluid device preview ios android iphone ipad smartphone fit screen small device',
                    'a'    => __('Yes. The viewer is responsive and you can set separate Width/Height for <strong>Desktop, Tablet and Mobile</strong>. A <strong>Preview Device</strong> switcher in the General tab lets you check each layout before publishing.', 'pdf-poster'),
                ],
                [
                    'q'    => __('How do I display or hide the filename?', 'pdf-poster'),
                    'tags' => 'filename file name title show hide display top',
                    'a'    => __('In the post editor open the <strong>Controls</strong> tab and toggle <strong>Display Filename</strong> to show or hide the PDF file name at the top of the viewer.', 'pdf-poster'),
                ],

                [
                    'q'    => __('How do I show or hide the download button?', 'pdf-poster'),
                    'tags' => 'download button enable disable hide remove show',
                    'a'    => __('In the post editor open the <strong>Actions</strong> tab and toggle <strong>Download Button</strong> on or off.', 'pdf-poster'),
                ],
                [
                    'q'    => __('How do I allow or disable printing?', 'pdf-poster'),
                    'tags' => 'print printing button enable disable allow',
                    'a'    => __('In the <strong>Actions</strong> tab, toggle <strong>Allow Printing</strong> to let visitors print the PDF, or turn it off to disable printing.', 'pdf-poster'),
                ],
                [
                    'q'    => __('How do I change the full-screen button label?', 'pdf-poster'),
                    'tags' => 'fullscreen full screen label text button rename',
                    'a'    => __('In the <strong>Actions</strong> tab, edit the <strong>Fullscreen Label</strong> field (default is "View Fullscreen").', 'pdf-poster'),
                ],
                [
                    'q'    => __('Can I customize the download button label?', 'pdf-poster'),
                    'tags' => 'download label text custom rename button position top bottom new tab pro',
                    'a'    => __('Yes, for PDFs embedded with <code>[pdf_embed]</code>: set <strong>Download Label</strong> in <strong>PDF Poster → Quick Embedder</strong>. The full-screen label is free on every document. A download label for each saved document, opening full screen in a new tab and moving the action bar are <strong>Pro</strong> features.', 'pdf-poster'),
                ],

                [
                    'q'    => __('How do I enable social sharing?', 'pdf-poster'),
                    'tags' => 'social share facebook twitter linkedin pinterest buttons enable',
                    'a'    => __('Open the <strong>Social Share</strong> tab in the post editor, toggle <strong>Enable Sharing</strong>, choose the position, and turn on the networks you want: <strong>Facebook, X/Twitter, LinkedIn and Pinterest</strong>.', 'pdf-poster'),
                ],

                [
                    'q'    => __('What is FlipBook mode / viewer?', 'pdf-poster'),
                    'tags' => 'flipbook flip book 3d page turn mode realistic viewer images gallery',
                    'a'    => __('The <strong>FlipBook viewer</strong> shows your PDF as a realistic page-turning book, with a page-flip sound you can switch off. You can also build the book from an ordered image gallery instead of a PDF. It is <strong>free</strong>: choose FlipBook in the block\'s Viewers panel or the document\'s settings.', 'pdf-poster'),
                ],
                [
                    'q'    => __('What is Slider mode / viewer?', 'pdf-poster'),
                    'tags' => 'slider slide swipe one page at a time viewer layout options mode menu catalogue',
                    'a'    => __('The <strong>Slider viewer</strong> shows one page at a time, swiped or clicked through, which suits menus, price lists and catalogues. It is <strong>free</strong>.', 'pdf-poster'),
                ],
                [
                    'q'    => __('What is Scroll mode / viewer?', 'pdf-poster'),
                    'tags' => 'scroll continuous scroll viewer layout options mode pro',
                    'pro'  => true,
                    'a'    => __('The <strong>Continuous Scroll viewer</strong> shows the document as one long scrolling reader. It is a <strong>Pro</strong> viewer. The free version has the Default, FlipBook and Slider viewers.', 'pdf-poster'),
                ],
                [
                    'q'    => __('Is there an interactive PDF Chatbot assistant?', 'pdf-poster'),
                    'tags' => 'chatbot assistant support help ai chat question answer instant query',
                    'a'    => __('Yes, PDF Poster includes this help assistant right in your admin dashboard. It answers setup, usage and configuration questions, and it is part of the <strong>free</strong> version.', 'pdf-poster'),
                ],
                [
                    'q'    => __('What is the Raw PDF viewer?', 'pdf-poster'),
                    'tags' => 'raw pdf clean no frame no toolbar raw_pdf shortcode',
                    'a'    => __('The <code>[raw_pdf id="123"]</code> shortcode embeds a saved PDF Poster document as a clean PDF with no frame or toolbar. It is included in the <strong>free</strong> version.', 'pdf-poster'),
                ],
                [
                    'q'    => __('What is the Adobe PDF viewer?', 'pdf-poster'),
                    'tags' => 'adobe pdf embed api viewer industry leading pro',
                    'pro'  => true,
                    'a'    => __('PDF Poster Pro includes the <strong>Adobe PDF Embed API</strong> viewer for a polished, industry-standard reading experience. This is a <strong>Pro</strong> feature.', 'pdf-poster'),
                ],
                [
                    'q'    => __('What is Reader Mode / Show Only PDF?', 'pdf-poster'),
                    'tags' => 'reader mode distraction free show only pdf clean minimal pro',
                    'pro'  => true,
                    'a'    => __('A distraction-free <strong>Reader Mode</strong> hides the background and viewer menu so only the PDF shows. This is a <strong>Pro</strong> feature.', 'pdf-poster'),
                ],

                [
                    'q'    => __('Can I show thumbnails or a sidebar navigation?', 'pdf-poster'),
                    'tags' => 'thumbnails sidebar navigation toggle panel auto open pro',
                    'pro'  => true,
                    'a'    => __('The <strong>thumbnail sidebar</strong> is a <strong>Pro</strong> feature.', 'pdf-poster'),
                ],
                [
                    'q'    => __('How do I set the initial page or zoom level?', 'pdf-poster'),
                    'tags' => 'initial page jump to page start zoom level scale default pro',
                    'pro'  => true,
                    'a'    => __('Setting a custom <strong>Initial Page</strong> (jump to page) and a default <strong>Zoom Level</strong> are <strong>Pro</strong> features.', 'pdf-poster'),
                ],
                [
                    'q'    => __('Can I enable a horizontal scrollbar or load the latest version?', 'pdf-poster'),
                    'tags' => 'horizontal scrollbar wide pdf load latest version cache pro',
                    'pro'  => true,
                    'a'    => __('<strong>Horizontal scrolling</strong> and "always load the latest document version" are <strong>Pro</strong> features.', 'pdf-poster'),
                ],
                [
                    'q'    => __('Can I configure Annotation Mode or open PDF links in a new tab?', 'pdf-poster'),
                    'tags' => 'annotation mode drawing comments notes highlights open link new tab window default viewer',
                    'a'    => __('Yes, both are <strong>free</strong>. <strong>Annotation mode</strong> shows the notes, highlights, comments and links already saved inside the PDF, and <strong>Open PDF links in a new tab</strong> keeps your page open when a reader clicks a link in the document.', 'pdf-poster'),
                ],

                [
                    'q'    => __('Can I open a PDF in a popup / modal?', 'pdf-poster'),
                    'tags' => 'popup modal lightbox trigger button image overlay',
                    'a'    => __('Yes, the <strong>popup (lightbox)</strong> viewer is <strong>free</strong>. It opens the PDF in a modal, triggered by a styled button or by an image, with your own alignment, image size and an optional PDF icon overlay.', 'pdf-poster'),
                ],

                [
                    'q'    => __('Can I protect the PDF content (disable right-click / copy)?', 'pdf-poster'),
                    'tags' => 'protect content security disable right click copy text selection lock password pro',
                    'pro'  => true,
                    'a'    => __('<strong>Content protection</strong> (blocking right-click, copy and text selection) is a <strong>Pro</strong> feature. Turning print and download off is free.', 'pdf-poster'),
                ],

                [
                    'q'    => __('Can I use a PDF from Google Drive or Dropbox?', 'pdf-poster'),
                    'tags' => 'google drive dropbox cloud storage import integration picker pro',
                    'pro'  => true,
                    'a'    => __('Importing PDFs from <strong>Google Drive</strong> and <strong>Dropbox</strong> is a <strong>Pro</strong> feature. In the free version you can embed any PDF by URL with <code>[pdf_embed url="..."]</code>, as long as its host allows it.', 'pdf-poster'),
                ],
                [
                    'q'    => __('What is the Google Doc Viewer fallback?', 'pdf-poster'),
                    'tags' => 'google doc viewer fallback browser compatibility edge bypass',
                    'a'    => __('The <strong>Google Doc Viewer</strong> fallback is an optional second way to show PDFs in browsers that mishandle inline PDFs (recommended for Edge). It is <strong>free</strong>.', 'pdf-poster'),
                ],

                [
                    'q'    => __('How do I add custom CSS to the viewer?', 'pdf-poster'),
                    'tags' => 'custom css style design branding appearance override class',
                    'a'    => __('Custom CSS is <strong>free</strong>. Add site-wide CSS under <strong>Settings → Custom CSS</strong>, or CSS and a CSS class for a single document or block in its own settings. Only Administrators and Editors can add or change custom CSS.', 'pdf-poster'),
                ],
                [
                    'q'    => __('What are Presets and how do I use them?', 'pdf-poster'),
                    'tags' => 'preset presets global defaults reuse template site wide settings',
                    'a'    => __('<strong>Presets</strong> under <strong>Settings → Presets</strong> set the defaults every new PDF Poster starts from, so you configure once instead of on every document. They are <strong>free</strong>. Changing a preset affects documents you create afterwards. Pro adds a block preset library.', 'pdf-poster'),
                ],

                [
                    'q'    => __('What are the Pro features?', 'pdf-poster'),
                    'tags' => 'pro premium features upgrade paid list what extra',
                    'pro'  => true,
                    'a'    => __('PDF Poster <strong>Pro</strong> keeps every free feature and adds: the Adobe PDF Embed API and Continuous Scroll viewers; Reader Mode, a thumbnail sidebar, initial page and zoom, horizontal scrolling and a slimmer toolbar; a download label for each document, full screen in a new tab and a movable action bar; logo watermarks and anti-leak stamps; cover design; content protection; 7, 30 and 90 day analytics reports with CSV export; Google Drive and Dropbox import, a block preset library and 99 more templates; and priority support.', 'pdf-poster'),
                ],
                [
                    'q'    => __('How do I upgrade to Pro / where is pricing?', 'pdf-poster'),
                    'tags' => 'upgrade pro buy purchase premium price pricing cost plan',
                    'pro'  => true,
                    'a'    => __('You can upgrade from <strong>PDF Poster → Upgrade to PRO</strong> in the admin menu, or see all plans on the pricing page below.', 'pdf-poster'),
                ],

                [
                    'q'    => __('What PHP and WordPress versions are required?', 'pdf-poster'),
                    'tags' => 'php wordpress version requirement minimum wp compatibility',
                    'a'    => __('PDF Poster requires <strong>WordPress 6.3+</strong> and <strong>PHP 7.0+</strong>.', 'pdf-poster'),
                ],
                [
                    'q'    => __('Does it work with Elementor or other page builders?', 'pdf-poster'),
                    'tags' => 'elementor divi beaver builder page builder compatible works',
                    'a'    => __('Yes. Add a <strong>Shortcode</strong> widget in your page builder and paste <code>[pdf id="POST_ID"]</code> (or <code>[pdf_embed url="..."]</code>). This works in Elementor, Divi, Beaver Builder and similar builders.', 'pdf-poster'),
                ],
                [
                    'q'    => __('Does it work with WooCommerce?', 'pdf-poster'),
                    'tags' => 'woocommerce product page compatible shop store',
                    'a'    => __('Yes. Paste the PDF Poster shortcode into a WooCommerce product description or any product page area.', 'pdf-poster'),
                ],
                [
                    'q'    => __('Can I embed a PDF in a widget or sidebar?', 'pdf-poster'),
                    'tags' => 'widget sidebar embed pdf footer block widget area',
                    'a'    => __('Yes. Use a <strong>Shortcode</strong> or <strong>Text</strong> widget in your widget/sidebar area and paste the PDF Poster shortcode.', 'pdf-poster'),
                ],
                [
                    'q'    => __('Can I display multiple PDFs on one page?', 'pdf-poster'),
                    'tags' => 'multiple pdf same page several many embeds',
                    'a'    => __('Yes. Add several blocks or paste multiple shortcodes (each with its own ID/URL) on the same page — each embed works independently.', 'pdf-poster'),
                ],

                [
                    'q'    => __('My PDF is not showing / blank white screen', 'pdf-poster'),
                    'tags' => 'pdf not showing blank white screen not loading not displaying empty',
                    'a'    => __('Check: (1) the PDF source/URL is correct and publicly accessible, (2) for external files the server allows CORS, (3) try another browser, (4) clear your site/caching-plugin cache. Re-selecting the file in the post\'s <strong>PDF Source</strong> field often fixes it.', 'pdf-poster'),
                ],
                [
                    'q'    => __('The PDF loads very slowly', 'pdf-poster'),
                    'tags' => 'slow loading performance speed large file size',
                    'a'    => __('Large PDFs take longer to load. Turn on <strong>Fast loading</strong> (progressive rendering) so the first page appears while the rest downloads, compress the file before uploading, and make sure your hosting performs well.', 'pdf-poster'),
                ],
                [
                    'q'    => __('CORS error with an external PDF', 'pdf-poster'),
                    'tags' => 'cors error external url cross origin blocked',
                    'a'    => __('CORS errors come from the server hosting the PDF, not from PDF Poster. Either host the PDF on your own site, or use a host/server that sends the proper CORS headers.', 'pdf-poster'),
                ],
                [
                    'q'    => __('PDF not updating after I replaced the file (caching)', 'pdf-poster'),
                    'tags' => 'cache clear not updating old version caching plugin wp rocket',
                    'a'    => __('Purge your caching plugin (WP Rocket, W3 Total Cache, LiteSpeed, etc.) and your browser cache after changing a PDF. You can also exclude the page from caching.', 'pdf-poster'),
                ],

                [
                    'q'    => __('Where is the documentation?', 'pdf-poster'),
                    'tags' => 'docs documentation help guide manual tutorial',
                    'a'    => __('Full documentation is at <a href="https://bplugins.com/docs/pdf-poster/" target="_blank">bplugins.com/docs/pdf-poster</a>.', 'pdf-poster'),
                ],
                [
                    'q'    => __('How do I contact support or report a bug?', 'pdf-poster'),
                    'tags' => 'support contact help ticket email bug report issue problem',
                    'a'    => __('Open a ticket at <a href="https://bplugins.com/support/" target="_blank">bplugins.com/support</a>. Free users can also use the <a href="https://wordpress.org/support/plugin/pdf-poster/" target="_blank">WordPress.org support forum</a>.', 'pdf-poster'),
                ],
                [
                    'q'    => __('Where can I see a demo?', 'pdf-poster'),
                    'tags' => 'demo example preview try test sample',
                    'a'    => __('See live demos at <a href="https://pdfposter.com/demos/#ppd-gallery" target="_blank">pdfposter.com/demos</a>.', 'pdf-poster'),
                ],
            ];
        }
    }

    new PDFP_Chatbot();
}
