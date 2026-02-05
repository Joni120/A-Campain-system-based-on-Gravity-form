
/**
 * Gravity Forms Entry Approval System
 * ADMIN APPROVAL + MULTI SHORTCODE SAFE + RESPONSIVE
 *
 * Shortcodes:
 * [approved_entries_individual]
 * [approved_entries_organization]
 * [approved_entries_all]
 */

/* =============================
 * CONFIG
 * ============================= */
define('GF_APPROVAL_FORM_ID', 2);

define('GF_FIELD_ORG_NAME', 8);
define('GF_FIELD_PERSON_NAME', 9);
define('GF_FIELD_LOCATION', 12);
define('GF_FIELD_STATEMENT', 21);
define('GF_FIELD_ENTRY_TYPE', 5);

define('GF_PER_PAGE', 10);

/* =============================
 * ADMIN APPROVAL SIDEBAR
 * ============================= */
add_action('gform_entry_detail_sidebar_after', function ($form, $entry) {

    if ((int) $form['id'] !== GF_APPROVAL_FORM_ID) return;
    if (!current_user_can('administrator')) return;

    $approved = gform_get_meta($entry['id'], 'is_approved') === '1';
    ?>
    <div style="padding:15px;border-radius:6px;
        background:<?php echo $approved ? '#d4edda' : '#fff3cd'; ?>;
        border:1px solid <?php echo $approved ? '#c3e6cb' : '#ffeaa7'; ?>;">
        <strong><?php echo $approved ? '✓ Approved' : '⏳ Pending'; ?></strong><br><br>
        <button class="button <?php echo $approved ? '' : 'button-primary'; ?>"
            data-entry="<?php echo esc_attr($entry['id']); ?>"
            data-action="<?php echo $approved ? 'unapprove' : 'approve'; ?>">
            <?php echo $approved ? 'Unapprove' : 'Approve'; ?>
        </button>
    </div>
    <?php
}, 10, 2);

/* =============================
 * APPROVAL AJAX (ADMIN ONLY)
 * ============================= */
add_action('wp_ajax_gf_toggle_approval', function () {

    if (!current_user_can('administrator')) {
        wp_send_json_error('Admins only');
    }

    check_ajax_referer('gf_approve_nonce', 'nonce');

    $entry_id = (int) ($_POST['entry_id'] ?? 0);
    $mode     = sanitize_text_field($_POST['mode'] ?? '');

    if (!$entry_id) {
        wp_send_json_error('Invalid entry');
    }

    if ($mode === 'approve') {
        gform_update_meta($entry_id, 'is_approved', '1');
    } else {
        gform_delete_meta($entry_id, 'is_approved');
    }

    wp_send_json_success();
});

/* =============================
 * ADMIN JS (LOADS EVERYWHERE)
 * ============================= */
add_action('admin_footer', function () {

    if (!current_user_can('administrator')) return;

    $nonce = wp_create_nonce('gf_approve_nonce');
    ?>
    <script>
    jQuery(document).on('click','[data-entry]',function(e){
        e.preventDefault();

        const btn = jQuery(this);

        jQuery.post(ajaxurl,{
            action: 'gf_toggle_approval',
            entry_id: btn.data('entry'),
            mode: btn.data('action'),
            nonce: '<?php echo esc_js($nonce); ?>'
        },function(resp){
            if(resp.success){
                location.reload();
            } else {
                alert('Approval failed');
            }
        });
    });
    </script>
    <?php
});

/* =============================
 * SAFE PERSON NAME
 * ============================= */
function gf_get_person_name($entry) {

    if ($v = rgar($entry, GF_FIELD_PERSON_NAME)) return $v;

    $f = rgar($entry, GF_FIELD_PERSON_NAME . '.3');
    $l = rgar($entry, GF_FIELD_PERSON_NAME . '.6');

    return trim($f . ' ' . $l);
}

/* =============================
 * CORE RENDER (ISOLATED INSTANCE)
 * ============================= */
function gf_render_entries($type = 'all') {

    static $instance = 0;
    $instance++;
    $uid = 'gf-box-' . $instance;

    $entries = GFAPI::get_entries(GF_APPROVAL_FORM_ID, ['status' => 'active']);
    if (is_wp_error($entries)) return '<p>Error loading entries.</p>';

    $items = [];

    foreach ($entries as $entry) {

        if (gform_get_meta($entry['id'], 'is_approved') !== '1') continue;

        $t = strtolower((string) rgar($entry, GF_FIELD_ENTRY_TYPE));
        $is_ind = strpos($t, 'individual') !== false;
        $is_org = strpos($t, 'organisation') !== false || strpos($t, 'organization') !== false;

        if ($type === 'individual' && !$is_ind) continue;
        if ($type === 'organization' && !$is_org) continue;

        $items[] = [
            'org'    => rgar($entry, GF_FIELD_ORG_NAME),
            'person' => gf_get_person_name($entry),
            'loc'    => rgar($entry, GF_FIELD_LOCATION),
            'stmt'   => rgar($entry, GF_FIELD_STATEMENT),
        ];
    }

    ob_start(); ?>

<div id="<?php echo esc_attr($uid); ?>" class="gf-wrapper">

    <div class="gf-count">
        <?php echo ucfirst($type); ?>: <strong><?php echo count($items); ?></strong>
    </div>

    <div class="gf-list">
        <?php foreach ($items as $it): ?>
            <div class="gf-item">

                <div class="gf-org <?php echo empty($it['org']) ? 'gf-org-empty' : ''; ?>">
                    <?php echo $it['org'] ? esc_html($it['org']) : '&nbsp;'; ?>
                </div>

                <?php if ($it['person']): ?>
                    <div class="gf-person"><?php echo esc_html($it['person']); ?></div>
                <?php endif; ?>

                <?php if ($it['loc']): ?>
                    <div class="gf-loc">🌍 <?php echo esc_html($it['loc']); ?></div>
                <?php endif; ?>

                <?php if ($it['stmt']): ?>
                    <button type="button" class="gf-toggle">
                        <span class="arrow">▶</span> Statement
                    </button>
                    <div class="gf-stmt">
                        <?php echo nl2br(esc_html($it['stmt'])); ?>
                    </div>
                <?php endif; ?>

            </div>
        <?php endforeach; ?>
    </div>

    <div class="gf-pages"></div>
</div>

<style>
#<?php echo $uid; ?>{width:100%;font-size:14px}
#<?php echo $uid; ?> .gf-list{border:1px solid #ddd;padding:10px}
#<?php echo $uid; ?> .gf-item{display:none;border-bottom:1px solid #eee;padding:12px 0}
#<?php echo $uid; ?> .gf-org{font-weight:600;min-height:1.4em}
#<?php echo $uid; ?> .gf-org-empty{visibility:hidden}
#<?php echo $uid; ?> .gf-toggle{background:none;border:0;color:#0073aa;cursor:pointer;display:flex;gap:6px}
#<?php echo $uid; ?> .arrow{transition:.25s}
#<?php echo $uid; ?> .gf-toggle.open .arrow{transform:rotate(90deg)}
#<?php echo $uid; ?> .gf-stmt{display:none;margin-top:6px;border-left:3px solid #ddd;padding-left:10px}
#<?php echo $uid; ?> .gf-pages{display:flex;justify-content:center;gap:10px;margin-top:10px}
</style>

<script>
(function(){
    const box=document.getElementById('<?php echo $uid; ?>');
    const items=[...box.querySelectorAll('.gf-item')];
    const pager=box.querySelector('.gf-pages');
    let page=1, per=<?php echo GF_PER_PAGE; ?>;
    const total=Math.ceil(items.length/per);

    function render(){
        items.forEach((el,i)=>{
            el.style.display = (i >= (page-1)*per && i < page*per) ? 'block' : 'none';
        });
        pager.querySelector('.info').textContent = `Page ${page}/${total}`;
        pager.querySelector('.prev').disabled = page===1;
        pager.querySelector('.next').disabled = page===total;
    }

    pager.innerHTML = `
        <button class="prev">◀</button>
        <span class="info"></span>
        <button class="next">▶</button>
    `;

    pager.querySelector('.prev').onclick=()=>{ if(page>1){page--;render();}};
    pager.querySelector('.next').onclick=()=>{ if(page<total){page++;render();}};

    box.addEventListener('click',e=>{
        const btn=e.target.closest('.gf-toggle');
        if(!btn) return;
        btn.classList.toggle('open');
        const stmt=btn.nextElementSibling;
        stmt.style.display = stmt.style.display==='block'?'none':'block';
    });

    render();
})();
</script>

<?php
    return ob_get_clean();
}

/* =============================
 * SHORTCODES
 * ============================= */
add_shortcode('approved_entries_individual', fn()=>gf_render_entries('individual'));
add_shortcode('approved_entries_organization', fn()=>gf_render_entries('organization'));
add_shortcode('approved_entries_all', fn()=>gf_render_entries('all'));
