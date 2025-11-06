<?php
/**
 * Plugin Name: Umami Analytics
 * Description: Adds your Umami tracking script, shows dashboard widget (7 days) and an admin Reports page (day/week/month).
 * Version: 1.0
 * Author: Jason Lawton
 * Text Domain: umami-analytics
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Umami_Analytics_Plugin {

    private $option_name = 'umami_analytics_settings';

    public function __construct() {
        add_action( 'admin_menu', array( $this, 'add_admin_pages' ) );
        add_action( 'admin_init', array( $this, 'register_settings' ) );
        add_action( 'wp_head', array( $this, 'print_umami_script' ) );
        add_action( 'wp_dashboard_setup', array( $this, 'add_dashboard_widget' ) );
        add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_assets' ) );

        add_action( 'wp_ajax_umami_get_stats', array( $this, 'ajax_get_stats' ) );
        // Quick stats for dashboard (last 7 days with previous period comparison)
        add_action( 'wp_ajax_umami_quick_stats', array( $this, 'ajax_quick_stats' ) );

        // Get the graph of pageviews over time separately
        add_action( 'wp_ajax_umami_pageviews_over_time', array( $this, 'ajax_pageviews_over_time' ) );

        // Add Settings link on the Plugins listing (appears on same line as Deactivate)
        add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), array( $this, 'add_settings_link' ) );
    }

    public function get_settings() {
        $defaults = array(
            'script_url'  => '',
            'site_id'     => '',
            'enabled'     => '1',
            'api_key'     => '',
            'api_endpoint'=> 'https://api.umami.is',
        );
        $opts = get_option( $this->option_name, array() );
        return wp_parse_args( $opts, $defaults );
    }

    public function register_settings() {
        register_setting( 'umami_analytics_group', $this->option_name, array(
            'sanitize_callback' => array( $this, 'sanitize_settings' ),
        ) );

        add_settings_section( 'umami_main', 'Umami Settings', null, 'umami_analytics' );

        add_settings_field( 'enabled', 'Enable Umami', array( $this, 'field_enabled' ), 'umami_analytics', 'umami_main' );
        add_settings_field( 'script_url', 'Umami Script URL', array( $this, 'field_script_url' ), 'umami_analytics', 'umami_main' );
        add_settings_field( 'site_id', 'Umami Site ID', array( $this, 'field_site_id' ), 'umami_analytics', 'umami_main' );
        add_settings_field( 'api_endpoint', 'Umami API Endpoint', array( $this, 'field_api_endpoint' ), 'umami_analytics', 'umami_main' );
        add_settings_field( 'api_key', 'Umami API Key', array( $this, 'field_api_key' ), 'umami_analytics', 'umami_main' );
    }

    public function sanitize_settings( $input ) {
        $out = array();
        $out['script_url']   = isset( $input['script_url'] ) ? esc_url_raw( trim( $input['script_url'] ) ) : '';
        $out['site_id']      = isset( $input['site_id'] ) ? sanitize_text_field( trim( $input['site_id'] ) ) : '';
        $out['enabled']      = ( isset( $input['enabled'] ) && $input['enabled'] ) ? '1' : '0';
        $out['api_key']      = isset( $input['api_key'] ) ? sanitize_text_field( trim( $input['api_key'] ) ) : '';
        $out['api_endpoint'] = isset( $input['api_endpoint'] ) ? esc_url_raw( trim( $input['api_endpoint'] ) ) : '';
        return $out;
    }

    public function field_script_url() {
        $opts = $this->get_settings();
        printf( '<input type="url" name="%s[script_url]" value="%s" class="regular-text" />', esc_attr( $this->option_name ), esc_attr( $opts['script_url'] ) );
        echo '<p class="description">Full URL to your umami.js script, e.g. https://analytics.example.com/umami.js</p>';
    }

    public function field_site_id() {
        $opts = $this->get_settings();
        printf( '<input type="text" name="%s[site_id]" value="%s" class="regular-text" />', esc_attr( $this->option_name ), esc_attr( $opts['site_id'] ) );
        echo '<p class="description">Your Umami website/site id (data-website-id).</p>';
    }

    public function field_enabled() {
        $opts = $this->get_settings();
        $checked = ( $opts['enabled'] === '1' ) ? 'checked' : '';
        printf( '<label><input type="checkbox" name="%s[enabled]" value="1" %s /> %s</label>', esc_attr( $this->option_name ), $checked, esc_html__( 'Enable Umami tracking and admin features', 'umami-analytics' ) );
        echo '<p class="description">Uncheck to disable script injection and API requests without deactivating the plugin.</p>';
    }

    public function field_api_key() {
        $opts = $this->get_settings();
        printf( '<input type="text" name="%s[api_key]" value="%s" class="regular-text" />', esc_attr( $this->option_name ), esc_attr( $opts['api_key'] ) );
        echo '<p class="description">';
        echo 'Paste a read-only API key from your Umami instance. To obtain a key: log into your Umami dashboard as an admin, go to Settings → API Keys (or create a personal access token), create a key with access to website stats, then paste it here. The plugin will send it as the <code>x-umami-api-key</code> header when requesting the Umami API.';
        echo '</p>';
    }

    public function field_api_endpoint() {
        $opts = $this->get_settings();
        printf( '<input type="url" name="%s[api_endpoint]" value="%s" class="regular-text" />', esc_attr( $this->option_name ), esc_attr( $opts['api_endpoint'] ) );
        echo '<p class="description">';
        echo 'Default: <code>https://api.umami.is</code>. Double-check your Umami deployment and API documentation: <a href="https://umami.is/docs/" target="_blank" rel="noopener">https://umami.is/docs/</a>';
        echo '</p>';
    }

    public function add_admin_pages() {
        add_options_page( 'Umami Analytics', 'Umami Analytics', 'manage_options', 'umami-analytics', array( $this, 'settings_page' ) );
        add_menu_page( 'Umami Reports', 'Umami Reports', 'manage_options', 'umami-analytics-reports', array( $this, 'reports_page' ), 'dashicons-chart-area', 75 );
    }

    public function settings_page() {
        ?>
        <div class="wrap">
            <h1>Umami Analytics Settings</h1>
            <form method="post" action="options.php">
                <?php
                settings_fields( 'umami_analytics_group' );
                do_settings_sections( 'umami_analytics' );
                submit_button();
                ?>
            </form>
        </div>
        <?php
    }

    public function reports_page() {
        $nonce = wp_create_nonce( 'umami_reports_nonce' );
        ?>
        <div class="wrap">
            <h1>Umami Reports</h1>
            <p>Select range to load visitors from your Umami instance.</p>

            <select id="umami-period">
                <option value="day">Day</option>
                <option value="week" selected>Week</option>
                <option value="month">Month</option>
                <option value="7days">Last 7 days</option>
            </select>
            <button class="button" id="umami-load">Load</button>

            <div id="umami-cards" style="margin-top:18px;">
                <em>Loading weekly overview…</em>
            </div>
            
            <div id="umami-graph" style="margin-top:18px;">
                <em>Loading weekly overview…</em>
            </div>

            <div id="umami-error" style="margin-top:18px;">
                
            </div>
        </div>

        <style>
            /* reuse dashboard card styles for reports page */
            #umami-quick-cards{display:flex;gap:12px;flex-wrap:wrap;margin-top:8px}
            .umami-card{flex:1 1 150px;background:#fff;border:1px solid #e5e7eb;padding:12px;border-radius:6px;box-shadow:0 1px 2px rgba(0,0,0,.03)}
            .umami-card .label{font-size:12px;color:#6b7280;margin-bottom:6px}
            .umami-card .value{font-size:20px;font-weight:700}
            .umami-card .delta{font-size:12px;margin-top:6px}
            .umami-up{color:#16a34a} /* green */
            .umami-down{color:#ef4444} /* red */
            .umami-range{font-size:13px;color:#374151;margin-bottom:8px}
        </style>

        <script type="text/javascript">
        (function(){
            const ajax = '<?php echo admin_url( "admin-ajax.php" ); ?>';
            const nonce = '<?php echo $nonce; ?>';
            const cardsContainer = document.getElementById('umami-cards');
            const graphContainer = document.getElementById('umami-graph');
            const errorContainer = document.getElementById('umami-error');
            const periodSelect = document.getElementById('umami-period');
            const loadBtn = document.getElementById('umami-load');

            function renderCards(data) {
                // show current range above cards if available
                const curRange = data.current_range || null;
                let rangeHtml = '';
                if (curRange && curRange.start && curRange.end) {
                    rangeHtml = '<div class="umami-range"><strong>' + curRange.start + '</strong> — <strong>' + curRange.end + '</strong></div>';
                }

                const cards = [
                    { key: 'visitors', label: 'Visitors' },
                    { key: 'visits', label: 'Visits' },
                    { key: 'pageviews', label: 'Page Views' },
                    { key: 'bounceRate', label: 'Bounce rate' },
                    { key: 'visitDuration', label: 'Visit duration' }
                ];

                let out = rangeHtml + '<div id="umami-quick-cards">';
                cards.forEach(function(c){
                    const cur = data.current[c.key];
                    const prev = (data.previous && data.previous[c.key] !== undefined) ? data.previous[c.key] : null;
                    let deltaHtml = '<span class="delta">—</span>';
                    if (prev !== null && prev !== undefined && prev !== 0) {
                        const diff = (cur || 0) - prev;
                        const pct = Math.round((diff / prev) * 100);
                        const cls = (pct >= 0) ? 'umami-up' : 'umami-down';
                        const arrow = (pct >= 0) ? '▲' : '▼';
                        deltaHtml = '<div class="delta ' + cls + '">' + arrow + ' ' + Math.abs(pct) + '%</div>';
                    } else if ((prev === 0 || prev === null) && cur > 0) {
                        deltaHtml = '<div class="delta umami-up">▲ new</div>';
                    }

                    let displayVal = cur;
                    if (c.key === 'bounceRate' && cur !== null && cur !== undefined) {
                        // cur may already be a percentage number
                        displayVal = (Math.round(cur * 10) / 10) + '%';
                    } else if (c.key === 'visitDuration' && cur !== null && cur !== undefined) {
                        displayVal = Math.round(cur) + 's';
                    }

                    out += '<div class="umami-card"><div class="label">' + c.label + '</div><div class="value">' + (displayVal !== null && displayVal !== undefined ? displayVal : '—') + '</div>' + deltaHtml + '</div>';
                });
                out += '</div>';
                cardsContainer.innerHTML = out;
            }

            function showError(msg) {
                errorContainer.innerHTML = '<div style="color:red;">' + msg + '</div>';
            }

            function loadQuickStats() {
                cardsContainer.innerHTML = 'Loading…';
                graphContainer.innerHTML = 'Loading…';
                // Use same action as dashboard to fetch weekly quick stats
                fetch(ajax + '?action=umami_quick_stats', { credentials: 'same-origin' })
                    .then(r => r.json())
                    .then(d => {
                        if (!d.success) { showError(d.data); return; }
                        renderCards(d.data);
                    })
                    .catch(e => showError(e.message));
                // get the graph of pageviews over time separately
                fetch(ajax + '?action=umami_pageviews_over_time', { credentials: 'same-origin' })
                    .then(r => r.json())
                    .then(d => {
                        console.log( d.data );
                        if (!d.success) { showError(d.data); return; }
                        renderGraph(d.data);
                    })
                    .catch(e => showError(e.message));
            }

            /**
             * Render a bar chart of pageviews using Chart.js.
             * Expects data.pageviews to be an array of { x: ISODate|string, y: number } or similar.
             */
            function renderGraph(data) {
                // ensure we render into the reports page graph container
                let wrap = graphContainer.querySelector('#umami-chart-wrap');
                if (!wrap) {
                    wrap = document.createElement('div');
                    wrap.id = 'umami-chart-wrap';
                    wrap.style.marginTop = '16px';
                    wrap.style.minHeight = '220px';
                    graphContainer.appendChild(wrap);
                }
                // create canvas
                wrap.innerHTML = '<canvas id="umami-pageviews-chart" style="width:100%;height:220px;"></canvas>';
                const canvas = wrap.querySelector('#umami-pageviews-chart');
                if (!canvas) return;
                const ctx = canvas.getContext('2d');
 
                // normalize input arrays
                const pagePoints = Array.isArray(data.pageviews) ? data.pageviews : (data.pageviews && Array.isArray(data.pageviews.data) ? data.pageviews.data : []);
                const sessPoints = Array.isArray(data.sessions) ? data.sessions : (data.sessions && Array.isArray(data.sessions.data) ? data.sessions.data : []);
 
                // build maps keyed by the x (date) value so both series align
                const mapPage = {};
                const mapSess = {};
                const order = []; // preserve order of x values seen in pagePoints then sessPoints
 
                pagePoints.forEach(p => {
                    const x = (p.x ?? p.date ?? p.label ?? '').toString();
                    const y = Number(p.y ?? p.value ?? p.pageviews ?? 0) || 0;
                    mapPage[x] = y;
                    if (!order.includes(x)) order.push(x);
                });
                sessPoints.forEach(p => {
                    const x = (p.x ?? p.date ?? p.label ?? '').toString();
                    const y = Number(p.y ?? p.value ?? p.sessions ?? 0) || 0;
                    mapSess[x] = y;
                    if (!order.includes(x)) order.push(x);
                });
 
                // prepare labels and aligned values
                const labels = [];
                const pageValues = [];
                const sessValues = [];
                order.forEach(x => {
                    const dt = new Date(x);
                    labels.push(isNaN(dt.getTime()) ? x : dt.toLocaleDateString());
                    pageValues.push(mapPage[x] ?? 0);
                    sessValues.push(mapSess[x] ?? 0);
                });
 
                // render when Chart.js available
                function doRender() {
                    try {
                        if (window.umamiPageviewsChart) {
                            window.umamiPageviewsChart.destroy();
                            window.umamiPageviewsChart = null;
                        }
                        window.umamiPageviewsChart = new Chart(ctx, {
                            type: 'bar',
                            data: {
                                labels: labels,
                                datasets: [
                                    {
                                        label: 'Pageviews',
                                        data: pageValues,
                                        backgroundColor: 'rgba(59,130,246,0.85)',
                                        borderColor: 'rgba(59,130,246,1)',
                                        borderWidth: 1
                                    },
                                    {
                                        label: 'Sessions',
                                        data: sessValues,
                                        backgroundColor: 'rgba(16,185,129,0.85)', // green
                                        borderColor: 'rgba(16,185,129,1)',
                                        borderWidth: 1
                                    }
                                ]
                            },
                            options: {
                                responsive: true,
                                maintainAspectRatio: false,
                                plugins: { legend: { display: true } },
                                scales: {
                                    x: { ticks: { maxRotation: 0, autoSkip: true } },
                                    y: { beginAtZero: true }
                                }
                            }
                        });
                    } catch (err) {
                        console.error('Chart render error', err);
                        wrap.innerHTML = '<div style="color:red;">Chart render error</div>';
                    }
                }
 
                if (typeof Chart === 'undefined') {
                    const s = document.createElement('script');
                    s.src = 'https://cdn.jsdelivr.net/npm/chart.js';
                    s.onload = doRender;
                    s.onerror = function() {
                        wrap.innerHTML = '<div style="color:red;">Failed to load Chart.js</div>';
                    };
                    document.head.appendChild(s);
                } else {
                    doRender();
                }
             }

            // default to 7days on load
            periodSelect.value = '7days';
            // load initial quick stats (7days)
            loadQuickStats();

            // keep button for manual reload (period select kept for UX but quick stats endpoint currently returns 7days)
            loadBtn.addEventListener('click', function(e){
                e.preventDefault();
                loadQuickStats();
            });
        })();
        </script>
        <?php
    }

    public function print_umami_script() {
        $opts = $this->get_settings();
        if ( empty( $opts['script_url'] ) || empty( $opts['site_id'] ) || ( isset( $opts['enabled'] ) && $opts['enabled'] !== '1' ) ) {
            return;
        }

        $script_url = esc_url( $opts['script_url'] );
        $site_id    = esc_attr( $opts['site_id'] );

        echo sprintf( '<script defer data-website-id="%s" src="%s"></script>' . "\n", $site_id, $script_url );
    }

    public function add_dashboard_widget() {
        wp_add_dashboard_widget( 'umami_7days_widget', 'Umami — Last 7 days', array( $this, 'dashboard_widget_display' ) );
    }

    public function dashboard_widget_display() {
        ?>
        <div id="umami-dashboard">
            <div id="umami-dashboard-content">Loading…</div>
        </div>
        <style>
        /* simple card styles for quick stats */
        #umami-quick-cards{display:flex;gap:12px;flex-wrap:wrap}
        .umami-card{flex:1 1 150px;background:#fff;border:1px solid #e5e7eb;padding:12px;border-radius:6px;box-shadow:0 1px 2px rgba(0,0,0,.03)}
        .umami-card .label{font-size:12px;color:#6b7280;margin-bottom:6px}
        .umami-card .value{font-size:20px;font-weight:700}
        .umami-card .delta{font-size:12px;margin-top:6px}
        .umami-up{color:#16a34a} /* green */
        .umami-down{color:#ef4444} /* red */
        .umami-range{font-size:13px;color:#374151;margin-bottom:8px}
        </style>
        <script type="text/javascript">
        (function(){
            const ajax = '<?php echo admin_url( "admin-ajax.php" ); ?>';
            fetch(ajax + '?action=umami_quick_stats', { credentials: 'same-origin' })
                 .then(r => r.json())
                 .then(d => {
                     const el = document.getElementById('umami-dashboard-content');
                    if (!d.success) { el.innerHTML = '<div style="color:red;">' + d.data + '</div>'; return; }
                    const data = d.data;
                    console.log( data );
                    // show current range above cards if available
                    const curRange = data.current_range || null;
                    let rangeHtml = '';
                    if (curRange && curRange.start && curRange.end) {
                        rangeHtml = '<div class="umami-range"><strong>' + curRange.start + '</strong> — <strong>' + curRange.end + '</strong></div>';
                    }
                    // Build quick stat cards
                    const cards = [
                        { key: 'visitors', label: 'Visitors' },
                        { key: 'visits', label: 'Visits' },
                        { key: 'pageviews',   label: 'Page Views' },
                        { key: 'bounceRate', label: 'Bounce rate' },
                        { key: 'visitDuration', label: 'Visit duration' }
                    ];

                    let out = '<div id="umami-quick-cards">';
                    // prepend rangeHtml (will display above the cards when inserted)
                    out = rangeHtml + out;
                    cards.forEach(function(c){
                        const cur = data.current[c.key];
                        const prev = data.previous[c.key];
                        let deltaHtml = '<span class="delta">—</span>';
                        if (prev !== null && prev !== undefined && prev !== 0) {
                            const diff = cur - prev;
                            const pct = Math.round((diff / prev) * 100);
                            const cls = (pct >= 0) ? 'umami-up' : 'umami-down';
                            const arrow = (pct >= 0) ? '▲' : '▼';
                            deltaHtml = '<div class="delta ' + cls + '">' + arrow + ' ' + Math.abs(pct) + '%</div>';
                        } else if (prev === 0 && cur > 0) {
                            deltaHtml = '<div class="delta umami-up">▲ new</div>';
                        }

                        let displayVal = cur;
                        if (c.key === 'bounceRate' && cur !== null && cur !== undefined) {
                            displayVal = (Math.round(cur * 10) / 10) + '%';
                        } else if (c.key === 'visitDuration' && cur !== null && cur !== undefined) {
                            // show seconds with trailing 's'
                            displayVal = Math.round(cur) + 's';
                        }

                        out += '<div class="umami-card"><div class="label">' + c.label + '</div><div class="value">' + (displayVal !== null && displayVal !== undefined ? displayVal : '—') + '</div>' + deltaHtml + '</div>';
                    });
                    out += '</div>';
                    el.innerHTML = out;
                 })
                 .catch(e => document.getElementById('umami-dashboard-content').innerHTML = '<div style="color:red;">' + e.message + '</div>');
        })();
        </script>
        <?php
    }

    public function enqueue_admin_assets( $hook ) {
        // no external assets required for now; reserve for future.
    }

    public function ajax_get_stats() {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( 'Unauthorized' );
        }

        // Optional nonce check if requested by caller
        if ( isset( $_REQUEST['_wpnonce'] ) ) {
            if ( ! wp_verify_nonce( $_REQUEST['_wpnonce'], 'umami_reports_nonce' ) ) {
                wp_send_json_error( 'Invalid nonce' );
            }
        }

        $period = isset( $_REQUEST['period'] ) ? sanitize_text_field( $_REQUEST['period'] ) : '7days';
        $data = $this->get_umami_stats( $period );

        if ( is_wp_error( $data ) ) {
            wp_send_json_error( $data->get_error_message() );
        }

        wp_send_json_success( $data );
    }

    /**
     * Add a Settings link to the plugin action links on the Plugins page.
     *
     * @param array $links
     * @return array
     */
    public function add_settings_link( $links ) {
        $url = esc_url( admin_url( 'options-general.php?page=umami-analytics' ) );
        $settings_link = '<a href="' . $url . '">' . esc_html__( 'Settings', 'umami-analytics' ) . '</a>';
        array_unshift( $links, $settings_link );
        return $links;
    }

    /**
     * Attempt to fetch stats from Umami. Adjust endpoint construction if your Umami version differs.
     *
     * @param string $period
     * @return array|WP_Error
     */
    private function get_umami_stats( $period = '7days' ) {
        $opts = $this->get_settings();
        if ( empty( $opts['script_url'] ) || empty( $opts['site_id'] ) ) {
            return new WP_Error( 'missing_settings', 'Umami script URL or site ID not configured.' );
        }
 
        $script_url = trim( $opts['script_url'] );
        $site_id    = trim( $opts['site_id'] );
 
        // Prefer explicit API endpoint setting; fallback to deriving base from the script URL.
        $api_endpoint = isset( $opts['api_endpoint'] ) ? trim( $opts['api_endpoint'] ) : '';
        if ( ! empty( $api_endpoint ) ) {
            $api_base = rtrim( $api_endpoint, '/' );
            $parts = parse_url( $api_base );
            if ( ! $parts || empty( $parts['scheme'] ) || empty( $parts['host'] ) ) {
                return new WP_Error( 'invalid_api_endpoint', 'Invalid Umami API endpoint configured.' );
            }
        } else {
            $parts = parse_url( $script_url );
            if ( ! $parts || empty( $parts['scheme'] ) || empty( $parts['host'] ) ) {
                return new WP_Error( 'invalid_url', 'Invalid Umami script URL.' );
            }
            $api_base = $parts['scheme'] . '://' . $parts['host'];
            if ( ! empty( $parts['port'] ) ) {
                $api_base .= ':' . $parts['port'];
            }
        }
 
        // Construct stats endpoint using timestamp parameters.
        // The plugin converts the selected period into startAt/endAt (milliseconds) and unit.
        // NOTE: Umami examples use milliseconds (13-digit). If you need microseconds, adjust the math here.
        $now_ts = current_time( 'timestamp' ); // respects WP timezone
        $start_of_today_ts = strtotime( date( 'Y-m-d', $now_ts ) ); // seconds
 
        switch ( $period ) {
            case 'day':
                $start_ts = $start_of_today_ts; // start of today
                $end_ts   = $start_of_today_ts + 86400 - 1; // end of today (seconds)
                $unit     = 'hour';
                break;
            case 'month':
                $start_ts = strtotime( date( 'Y-m-01', $now_ts ) ); // start of month
                $end_ts   = $start_of_today_ts + 86400 - 1;
                $unit     = 'day';
                break;
            case 'week':
            case '7days':
            default:
                // last 7 days including today
                $start_ts = $start_of_today_ts - ( 6 * 86400 ); // 6 days before today -> 7 days total
                $end_ts   = $start_of_today_ts + 86400 - 1;
                $unit     = 'day';
                break;
        }
 
        // convert to milliseconds
        $startAt = intval( $start_ts * 1000 );
        $endAt   = intval( $end_ts * 1000 );
 
        // Use versioned API path per example: /v1/websites/{id}/stats
        $endpoint = $api_base . '/websites/' . rawurlencode( $site_id ) . '/stats?startAt=' . rawurlencode( $startAt ) . '&endAt=' . rawurlencode( $endAt ) . '&unit=' . rawurlencode( $unit );
 
        $args = array( 'timeout' => 10 );
        if ( ! empty( $opts['api_key'] ) ) {
            $args['headers'] = array(
                'x-umami-api-key' => $opts['api_key'],
            );
        }
 
        $resp = wp_remote_get( $endpoint, $args );
        if ( is_wp_error( $resp ) ) {
            return $resp;
        }
 
        $code = wp_remote_retrieve_response_code( $resp );
        $body = wp_remote_retrieve_body( $resp );
 
        // If non-2xx, include endpoint and a trimmed response body to help debug 404s.
        if ( $code < 200 || $code >= 300 ) {
            $trimmed = wp_trim_words( wp_strip_all_tags( $body ), 40, '...' );
            return new WP_Error( 'http_error', sprintf(
                'Umami API returned HTTP %1$s for endpoint %2$s. Response: %3$s',
                intval( $code ),
                esc_url_raw( $endpoint ),
                $trimmed
            ) );
        }
 
        if ( empty( $body ) ) {
            return new WP_Error( 'empty_response', 'Empty response from Umami API. Endpoint: ' . esc_url_raw( $endpoint ) );
        }

        // Save a short debug snapshot of the raw response so it can be inspected in the admin (transient) and optionally logged.
        $debug_snapshot = array(
            'endpoint'  => $endpoint,
            'http_code' => intval( $code ),
            'headers'   => (array) wp_remote_retrieve_headers( $resp ),
            'body'      => $body,
            'time'      => current_time( 'mysql' ),
        );
        // keep for 5 minutes
        set_transient( 'umami_last_api_response', $debug_snapshot, 5 * MINUTE_IN_SECONDS );

        // If WP_DEBUG is enabled, write a trimmed version to the PHP error log for quick debugging.
        if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
            error_log( sprintf(
                'Umami API (%s) %d: %s',
                $endpoint,
                intval( $code ),
                wp_trim_words( wp_strip_all_tags( $body ), 50, '...' )
            ) );
        }
 
        $json = json_decode( $body, true );
        if ( null === $json ) {
            // Provide body and endpoint when JSON parsing fails.
            $trimmed = wp_trim_words( wp_strip_all_tags( $body ), 40, '...' );
            return new WP_Error( 'json_error', 'Failed to parse JSON from Umami API. Endpoint: ' . esc_url_raw( $endpoint ) . '. Response: ' . $trimmed );
        }
 
        return $json;
    }

    /**
     * Return API base (string) or WP_Error.
     */
    private function determine_api_base() {
        $opts = $this->get_settings();
        $script_url = trim( $opts['script_url'] );
        $api_endpoint = isset( $opts['api_endpoint'] ) ? trim( $opts['api_endpoint'] ) : '';
        if ( ! empty( $api_endpoint ) ) {
            $api_base = rtrim( $api_endpoint, '/' );
            $parts = parse_url( $api_base );
            if ( ! $parts || empty( $parts['scheme'] ) || empty( $parts['host'] ) ) {
                return new WP_Error( 'invalid_api_endpoint', 'Invalid Umami API endpoint configured.' );
            }
            return $api_base;
        }

        $parts = parse_url( $script_url );
        if ( ! $parts || empty( $parts['scheme'] ) || empty( $parts['host'] ) ) {
            return new WP_Error( 'invalid_url', 'Invalid Umami script URL.' );
        }
        $api_base = $parts['scheme'] . '://' . $parts['host'];
        if ( ! empty( $parts['port'] ) ) {
            $api_base .= ':' . $parts['port'];
        }
        return $api_base;
    }

    /**
     * Fetch stats for explicit millisecond timestamps.
     */
    private function fetch_stats_range_ms( $startMs, $endMs, $unit = 'day' ) {
        $opts = $this->get_settings();
        $api_base = $this->determine_api_base();
        if ( is_wp_error( $api_base ) ) {
            return $api_base;
        }

        $site_id = trim( $opts['site_id'] );
        $endpoint = $api_base . '/websites/' . rawurlencode( $site_id ) . '/stats?startAt=' . rawurlencode( intval( $startMs ) ) . '&endAt=' . rawurlencode( intval( $endMs ) ) . '&unit=' . rawurlencode( $unit );

        // the api returns the following format:
        // {
        //     "pageviews": 61,
        //     "visitors": 51,
        //     "visits": 51,
        //     "bounces": 46,
        //     "totaltime": 1563,
        //     "comparison": {
        //         "pageviews": 0,
        //         "visitors": 0,
        //         "visits": 0,
        //         "bounces": 0,
        //         "totaltime": 0
        //     }
        // }

        $args = array( 'timeout' => 10 );
        if ( ! empty( $opts['api_key'] ) ) {
            $args['headers'] = array( 'x-umami-api-key' => $opts['api_key'] );
        }

        $resp = wp_remote_get( $endpoint, $args );
        if ( is_wp_error( $resp ) ) {
            return $resp;
        }

        $code = wp_remote_retrieve_response_code( $resp );
        $body = wp_remote_retrieve_body( $resp );
        if ( $code < 200 || $code >= 300 ) {
            $trimmed = wp_trim_words( wp_strip_all_tags( $body ), 40, '...' );
            return new WP_Error( 'http_error', sprintf( 'Umami API returned HTTP %1$s for endpoint %2$s. Response: %3$s', intval( $code ), esc_url_raw( $endpoint ), $trimmed ) );
        }
        if ( empty( $body ) ) {
            return new WP_Error( 'empty_response', 'Empty response from Umami API. Endpoint: ' . esc_url_raw( $endpoint ) );
        }

        // Save a short debug snapshot of the raw response so admins can inspect it (transient, 5 minutes)
        $debug_snapshot = array(
            'endpoint'  => $endpoint,
            'http_code' => intval( $code ),
            'headers'   => (array) wp_remote_retrieve_headers( $resp ),
            'body'      => $body,
            'time'      => current_time( 'mysql' ),
        );
        set_transient( 'umami_fetch_stats_range_ms', $debug_snapshot, 5 * MINUTE_IN_SECONDS );

        // If WP_DEBUG is enabled, write a trimmed version to the PHP error log for quick debugging.
        if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
            error_log( sprintf(
                'Umami API (%s) %d: %s',
                $endpoint,
                intval( $code ),
                wp_trim_words( wp_strip_all_tags( $body ), 50, '...' )
            ) );
        }

        $json = json_decode( $body, true );

        // calculate the bounce rate
        if ( isset( $json['bounces'] ) && isset( $json['visits'] ) ) {
            $bounces = intval( $json['bounces'] );
            $visits = intval( $json['visits'] );
            if ( $visits > 0 ) {
                $json['bounceRate'] = ( $bounces / $visits ) * 100; // percentage
            } else {
                $json['bounceRate'] = null;
            }
        } else {
            $json['bounceRate'] = null;
        }
        // calculate the previous bounce rate
        if ( isset( $json['comparison']['bounces'] ) && isset( $json['comparison']['visits'] ) ) {
            $bounces_prev = intval( $json['comparison']['bounces'] );
            $visits_prev = intval( $json['comparison']['visits'] );
            if ( $visits_prev > 0 ) {
                $json['comparison']['bounceRate'] = ( $bounces_prev / $visits_prev ) * 100; // percentage
            } else {
                $json['comparison']['bounceRate'] = null;
            }
        } else {
            $json['comparison']['bounceRate'] = null;
        }

        // calculate the average time by dividing the total time by the number of visits
        if ( isset( $json['totaltime'] ) && isset( $json['visits'] ) ) {
            $totaltime = floatval( $json['totaltime'] );
            $visits = intval( $json['visits'] );
            if ( $visits > 0 ) {
                $json['visitDuration'] = $totaltime / $visits; // average time in seconds
            } else {
                $json['visitDuration'] = null;
            }
        } else {
            $json['visitDuration'] = null;
        }
        // and again for the previous period
        if ( isset( $json['comparison']['totaltime'] ) && isset( $json['comparison']['visits'] ) ) {
            $totaltime_prev = floatval( $json['comparison']['totaltime'] );
            $visits_prev = intval( $json['comparison']['visits'] );
            if ( $visits_prev > 0 ) {
                $json['comparison']['visitDuration'] = $totaltime_prev / $visits_prev; // average time in seconds
            } else {
                $json['comparison']['visitDuration'] = null;
            }
        } else {
            $json['comparison']['visitDuration'] = null;
        }
        if ( null === $json ) {
            $trimmed = wp_trim_words( wp_strip_all_tags( $body ), 40, '...' );
            return new WP_Error( 'json_error', 'Failed to parse JSON from Umami API. Endpoint: ' . esc_url_raw( $endpoint ) . '. Response: ' . $trimmed );
        }
        $json['endpoint'] = $endpoint; // for debugging
        return $json;
    }
    
    /**
     * Fetch pageviews for explicit millisecond timestamps.
     */
    private function fetch_pageviews_range_ms( $startMs, $endMs, $unit = 'day' ) {
        $opts = $this->get_settings();
        $api_base = $this->determine_api_base();
        if ( is_wp_error( $api_base ) ) {
            return $api_base;
        }

        $site_id = trim( $opts['site_id'] );
        $endpoint = $api_base . '/websites/' . rawurlencode( $site_id ) . '/pageviews?startAt=' . rawurlencode( intval( $startMs ) ) . '&endAt=' . rawurlencode( intval( $endMs ) ) . '&unit=' . rawurlencode( $unit ) . '&timezone=' . rawurlencode( wp_timezone_string() );

        // the api returns the following format:
        // {
        // "pageviews": [
        //     {
        //     "x": "2025-10-29T04:00:00Z",
        //     "y": 5
        //     },
        //     {
        //     "x": "2025-10-30T04:00:00Z",
        //     "y": 6
        //     },
        //     {
        //     "x": "2025-10-31T04:00:00Z",
        //     "y": 11
        //     },
        //     {
        //     "x": "2025-11-01T04:00:00Z",
        //     "y": 16
        //     },
        //     {
        //     "x": "2025-11-02T04:00:00Z",
        //     "y": 10
        //     },
        //     {
        //     "x": "2025-11-03T05:00:00Z",
        //     "y": 12
        //     },
        //     {
        //     "x": "2025-11-04T05:00:00Z",
        //     "y": 13
        //     },
        //     {
        //     "x": "2025-11-05T05:00:00Z",
        //     "y": 18
        //     }
        // ],
        // "sessions": [
        //     {
        //     "x": "2025-10-29T04:00:00Z",
        //     "y": 5
        //     },
        //     {
        //     "x": "2025-10-30T04:00:00Z",
        //     "y": 5
        //     },
        //     {
        //     "x": "2025-10-31T04:00:00Z",
        //     "y": 11
        //     },
        //     {
        //     "x": "2025-11-01T04:00:00Z",
        //     "y": 16
        //     },
        //     {
        //     "x": "2025-11-02T04:00:00Z",
        //     "y": 10
        //     },
        //     {
        //     "x": "2025-11-03T05:00:00Z",
        //     "y": 12
        //     },
        //     {
        //     "x": "2025-11-04T05:00:00Z",
        //     "y": 9
        //     },
        //     {
        //     "x": "2025-11-05T05:00:00Z",
        //     "y": 15
        //     }
        // ]
        // }

        $args = array( 'timeout' => 10 );
        if ( ! empty( $opts['api_key'] ) ) {
            $args['headers'] = array( 'x-umami-api-key' => $opts['api_key'] );
        }

        $resp = wp_remote_get( $endpoint, $args );
        if ( is_wp_error( $resp ) ) {
            return $resp;
        }

        $code = wp_remote_retrieve_response_code( $resp );
        $body = wp_remote_retrieve_body( $resp );
        if ( $code < 200 || $code >= 300 ) {
            $trimmed = wp_trim_words( wp_strip_all_tags( $body ), 40, '...' );
            return new WP_Error( 'http_error', sprintf( 'Umami API returned HTTP %1$s for endpoint %2$s. Response: %3$s', intval( $code ), esc_url_raw( $endpoint ), $trimmed ) );
        }
        if ( empty( $body ) ) {
            return new WP_Error( 'empty_response', 'Empty response from Umami API. Endpoint: ' . esc_url_raw( $endpoint ) );
        }

        // Save a short debug snapshot of the raw response so admins can inspect it (transient, 5 minutes)
        $debug_snapshot = array(
            'endpoint'  => $endpoint,
            'http_code' => intval( $code ),
            'headers'   => (array) wp_remote_retrieve_headers( $resp ),
            'body'      => $body,
            'time'      => current_time( 'mysql' ),
        );
        set_transient( 'umami_fetch_pageviews_range_ms', $debug_snapshot, 5 * MINUTE_IN_SECONDS );

        // If WP_DEBUG is enabled, write a trimmed version to the PHP error log for quick debugging.
        if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
            error_log( sprintf(
                'Umami API (%s) %d: %s',
                $endpoint,
                intval( $code ),
                wp_trim_words( wp_strip_all_tags( $body ), 50, '...' )
            ) );
        }

        $json = json_decode( $body, true );

        if ( null === $json ) {
            $trimmed = wp_trim_words( wp_strip_all_tags( $body ), 40, '...' );
            return new WP_Error( 'json_error', 'Failed to parse JSON from Umami API. Endpoint: ' . esc_url_raw( $endpoint ) . '. Response: ' . $trimmed );
        }
        $json['endpoint'] = $endpoint; // for debugging
        return $json;
    }

    /**
     * Compute simple totals and some derived metrics from a stats response.
     * Returns array: ['visitors'=>int, 'visits'=>int, 'pageviews'=>int, 'bounces'=>float|null, 'totaltime'=>float|null]
     */
    private function compute_totals_from_series( $json ) {
        $tot = array(
            'visitors' => 0,
            'visits' => 0,
            'pageviews' => 0,
            'bounces' => null,
            'totaltime' => null,
        );

        $bounce_weight = 0;
        $bounce_acc = 0;
        $duration_weight = 0;
        $duration_acc = 0;

        if ( isset( $json['results'] ) && is_array( $json['results'] ) ) {
            foreach ( $json['results'] as $row ) {
                // visitors
                if ( isset( $row['visitors'] ) ) {
                    $tot['visitors'] += intval( $row['visitors'] );
                } elseif ( isset( $row['value'] ) ) {
                    $tot['visitors'] += intval( $row['value'] );
                }
                // visits
                if ( isset( $row['visits'] ) ) {
                    $tot['visits'] += intval( $row['visits'] );
                }
                // views / pageviews
                if ( isset( $row['pageviews'] ) ) {
                    $tot['pageviews'] += intval( $row['pageviews'] );
                } elseif ( isset( $row['pageviews'] ) ) {
                    $tot['pageviews'] += intval( $row['pageviews'] );
                }

                // bounceRate might be provided as fraction (0.XX) or percent number
                if ( isset( $row['bounces'] ) && isset( $row['visits'] ) ) {
                    $br = floatval( $row['bounces'] );
                    $w = intval( $row['visits'] );
                    $bounce_acc += $br * $w;
                    $bounce_weight += $w;
                }

                // average session duration per interval (in seconds) weighted by visits or visitors
                if ( isset( $row['totaltime'] ) && isset( $row['visits'] ) ) {
                    $dur = floatval( $row['totaltime'] );
                    $w = intval( $row['visits'] );
                    $duration_acc += $dur * $w;
                    $duration_weight += $w;
                } elseif ( isset( $row['avg_session_duration'] ) && isset( $row['visits'] ) ) {
                    $dur = floatval( $row['avg_session_duration'] );
                    $w = intval( $row['visits'] );
                    $duration_acc += $dur * $w;
                    $duration_weight += $w;
                }
            }
        }

        if ( $bounce_weight > 0 ) {
            // If bounceRate looks like fraction (0-1), convert to percent
            $avg_br = $bounce_acc / $bounce_weight;
            if ( $avg_br <= 1 ) {
                $avg_br = $avg_br * 100;
            }
            $tot['bounces'] = $avg_br;
        }
        if ( $duration_weight > 0 ) {
            $tot['totaltime'] = $duration_acc / $duration_weight;
        }
        return $tot;
    }

    /**
     * AJAX handler to return quick stats (current 7 days + previous 7 days totals).
     */
    public function ajax_quick_stats() {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( 'Unauthorized' );
        }

        // Compute accurate day boundaries using the site's timezone (wp_timezone()).
        if ( function_exists( 'wp_timezone' ) ) {
            $tz = wp_timezone();
        } else {
            $tz_string = get_option( 'timezone_string' );
            $tz = $tz_string ? new DateTimeZone( $tz_string ) : new DateTimeZone( 'UTC' );
        }

        $today = new DateTimeImmutable( 'now', $tz );
        $start_of_today = (int) $today->setTime( 0, 0, 0 )->getTimestamp();
        $end_of_today   = (int) $today->setTime( 23, 59, 59 )->getTimestamp();

        // Current period: last 7 days including today
        $days = 7;
        $start_current = $start_of_today - ( ( $days ) * DAY_IN_SECONDS ); // start 7 days before today
        $end_current   = $end_of_today; // end of today

        // Previous period immediately before current (same length)
        $period_seconds = $end_current - $start_current + 1;
        $start_prev = $start_current - $period_seconds;
        $end_prev   = $start_current - 1;
        
        $unit = 'day';
        $cur_json = $this->fetch_stats_range_ms( intval( $start_current * 1000 ), intval( $end_current * 1000 ), $unit );
        if ( is_wp_error( $cur_json ) ) {
            wp_send_json_error( $cur_json->get_error_message() );
        }

        // Build human-readable ranges (site timezone aware)
        $format = 'M j, Y';
        $current_range = array(
            'start' => date_i18n( $format, $start_current ),
            'end'   => date_i18n( $format, $end_current ),
        );
        $previous_range = array(
            'start' => date_i18n( $format, $start_prev ),
            'end'   => date_i18n( $format, $end_prev ),
        );

        // Normalize nulls for client render
        foreach ( array( 'visitors', 'visits', 'pageviews', 'bounces', 'totaltime' ) as $k ) {
            if ( ! isset( $cur_tot[ $k ] ) ) $cur_tot[ $k ] = null;
            if ( ! isset( $prev_tot[ $k ] ) ) $prev_tot[ $k ] = null;
        }

        wp_send_json_success( array(
            'current' => $cur_json,
            'previous' => $cur_json['comparison'] ?? [],
            'currentTS' => $start_current,
            'previousTS' => $end_current,
            'current_range' => $current_range,
            'previous_range' => $previous_range,
        ) );
    }

    public function ajax_pageviews_over_time() {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( 'Unauthorized' );
        }

        // For the dashboard and reports, we fetch pageviews over the last 7 days including today.
        if ( function_exists( 'wp_timezone' ) ) {
            $tz = wp_timezone();
        } else {
            $tz_string = get_option( 'timezone_string' );
            $tz = $tz_string ? new DateTimeZone( $tz_string ) : new DateTimeZone( 'UTC' );
        }

        $today = new DateTimeImmutable( 'now', $tz );
        $start_of_today = (int) $today->setTime( 0, 0, 0 )->getTimestamp();
        $end_of_today   = (int) $today->setTime( 23, 59, 59 )->getTimestamp();

        $days = 7;
        $start_ts = $start_of_today - ( ( $days ) * DAY_IN_SECONDS ); // start 7 days before today
        $end_ts   = $end_of_today; // end of today

        $unit = 'day';
        $json = $this->fetch_pageviews_range_ms( intval( $start_ts * 1000 ), intval( $end_ts * 1000 ), $unit );
        if ( is_wp_error( $json ) ) {
            wp_send_json_error( $json->get_error_message() );
        }

        // Extract time series of pageviews
        // $data_points = array();
        // if ( isset( $json['results'] ) && is_array( $json['results'] ) ) {
        //     foreach ( $json['results'] as $row ) {
        //         if ( isset( $row['date'] ) && isset( $row['pageviews'] ) ) {
        //             $data_points[] = array(
        //                 'date' => $row['date'],
        //                 'pageviews' => intval( $row['pageviews'] ),
        //             );
        //         }
        //     }
        // }

        wp_send_json_success( array(
            'pageviews' => $json['pageviews'] ?? 0,
            'sessions' => $json['sessions'] ?? 0,
            'startTS' => $start_ts,
            'endTS' => $end_ts,
            'endpoint' => $json['endpoint'] ?? '', // for debugging
        ) );
    }
}

new Umami_Analytics_Plugin();