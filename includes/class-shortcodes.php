<?php
if (!defined('ABSPATH')) { exit; }

class WPWP_Shortcodes {
    public function register(): void {
        add_shortcode('wpwp_preferences', [$this, 'prefs_form']);
        add_action('admin_post_wpwp_save_prefs', [$this, 'handle_save_prefs']);
        add_action('admin_post_nopriv_wpwp_save_prefs', [$this, 'require_login']);
        add_action('wp_ajax_wpwp_save_prefs', [$this, 'handle_save_prefs_ajax']);
        add_action('wp_ajax_nopriv_wpwp_save_prefs', [$this, 'require_login']);
    }

    public function prefs_form($atts = []): string {
        if (!is_user_logged_in()) {
            return '<p>' . esc_html__('Please log in to manage notification preferences.', 'wp-webpush') . '</p>';
        }
        $user_id = get_current_user_id();
        $prefs = wpwp_user_prefs($user_id);
        $topics = wpwp_user_topics($user_id);
        $action = esc_url(admin_url('admin-post.php'));
        ob_start();
        ?>
        <form method="post" action="<?php echo $action; ?>" class="wpwp-prefs-form" id="wpwp-prefs-form">
            <?php wp_nonce_field('wpwp_save_prefs'); ?>
            <input type="hidden" name="action" value="wpwp_save_prefs"/>
            <label><input type="checkbox" name="prefs[announcements]" value="1" <?php checked(!empty($prefs['announcements'])); ?>/> <?php _e('Announcements', 'wp-webpush'); ?></label><br>
            <label><input type="checkbox" name="prefs[posts]" value="1" <?php checked(!empty($prefs['posts'])); ?>/> <?php _e('New Posts', 'wp-webpush'); ?></label><br>
            <label><input type="checkbox" name="prefs[woocommerce]" value="1" <?php checked(!empty($prefs['woocommerce'])); ?>/> <?php _e('WooCommerce Orders', 'wp-webpush'); ?></label><br>
            <fieldset style="margin-top:10px">
                <legend><?php _e('Topics (Categories)', 'wp-webpush'); ?></legend>
                <?php foreach (get_terms(['taxonomy'=>'category','hide_empty'=>false]) as $t): ?>
                    <label style="margin-right:10px"><input type="checkbox" name="topics[]" value="<?php echo intval($t->term_id); ?>" <?php checked(in_array((int)$t->term_id, $topics, true)); ?>> <?php echo esc_html($t->name); ?></label>
                <?php endforeach; ?>
            </fieldset>
            <?php if (taxonomy_exists('product_cat')): ?>
            <fieldset style="margin-top:8px">
                <legend><?php _e('Topics (Product Categories)', 'wp-webpush'); ?></legend>
                <?php foreach (get_terms(['taxonomy'=>'product_cat','hide_empty'=>false]) as $t): ?>
                    <label style="margin-right:10px"><input type="checkbox" name="topics[]" value="<?php echo intval($t->term_id); ?>" <?php checked(in_array((int)$t->term_id, $topics, true)); ?>> <?php echo esc_html($t->name); ?></label>
                <?php endforeach; ?>
            </fieldset>
            <?php endif; ?>
            <button type="submit" class="button" id="wpwp-save-btn"><?php _e('Save Preferences', 'wp-webpush'); ?></button>
            <span id="wpwp-save-msg" style="margin-left:8px"></span>
        </form>
        <script>
        (function(){
          var form=document.getElementById('wpwp-prefs-form'); if(!form) return;
          form.addEventListener('submit', function(ev){
            ev.preventDefault();
            var fd=new FormData(form);
            var prefs={}; ['announcements','posts','woocommerce'].forEach(function(k){ prefs[k]=fd.get('prefs['+k+']')?1:0; });
            var topics=[]; (form.querySelectorAll('input[name="topics[]"]:checked')||[]).forEach(function(el){ topics.push(parseInt(el.value,10));});
            var nonce=form.querySelector('input[name="_wpnonce"]').value;
            var msg=document.getElementById('wpwp-save-msg'); var btn=document.getElementById('wpwp-save-btn');
            btn.disabled=true; msg.textContent='...';
            fetch('<?php echo esc_js(admin_url('admin-ajax.php')); ?>', {
              method:'POST', headers:{'Content-Type':'application/x-www-form-urlencoded'},
              body:new URLSearchParams({ action:'wpwp_save_prefs', _wpnonce:nonce, prefs: JSON.stringify(prefs), topics: JSON.stringify(topics) })
            }).then(function(r){return r.json();}).then(function(res){
              msg.textContent = res && res.ok ? 'Saved' : 'Error';
            }).catch(function(){ msg.textContent='Error'; }).finally(function(){ btn.disabled=false; });
          });
        })();
        </script>
        <?php
        return ob_get_clean();
    }

    public function handle_save_prefs(): void {
        if (!is_user_logged_in() || !check_admin_referer('wpwp_save_prefs')) wp_die('Not allowed');
        $user_id = get_current_user_id();
        $prefs = isset($_POST['prefs']) ? array_map('intval', (array)$_POST['prefs']) : [];
        $topics = isset($_POST['topics']) ? array_map('intval', (array)$_POST['topics']) : [];
        $store = [
            'announcements' => !empty($prefs['announcements']) ? 1 : 0,
            'posts' => !empty($prefs['posts']) ? 1 : 0,
            'woocommerce' => !empty($prefs['woocommerce']) ? 1 : 0,
        ];
        update_user_meta($user_id, 'wpwp_prefs', $store);
        update_user_meta($user_id, 'wpwp_topics', array_values(array_unique($topics)));
        wp_safe_redirect(wp_get_referer() ?: home_url('/'));
        exit;
    }

    public function require_login(): void {
        wp_safe_redirect(wp_login_url(wp_get_referer() ?: home_url('/')));
        exit;
    }

    // AJAX save
    public function handle_save_prefs_ajax(): void {
        if (!is_user_logged_in() || !check_ajax_referer('wpwp_save_prefs', '_wpnonce', false)) {
            wp_send_json(['ok'=>false], 200);
        }
        $user_id = get_current_user_id();
        $prefsJson = isset($_POST['prefs']) ? (string)$_POST['prefs'] : '{}';
        $topicsJson = isset($_POST['topics']) ? (string)$_POST['topics'] : '[]';
        $prefs = json_decode($prefsJson, true); if (!is_array($prefs)) $prefs=[];
        $topics = json_decode($topicsJson, true); if (!is_array($topics)) $topics=[];
        $store = [
            'announcements' => !empty($prefs['announcements']) ? 1 : 0,
            'posts' => !empty($prefs['posts']) ? 1 : 0,
            'woocommerce' => !empty($prefs['woocommerce']) ? 1 : 0,
        ];
        update_user_meta($user_id, 'wpwp_prefs', $store);
        update_user_meta($user_id, 'wpwp_topics', array_values(array_unique(array_map('intval',$topics))));
        wp_send_json(['ok'=>true]);
    }
}
