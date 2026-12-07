        </main>
    </div><!-- /.admin-main -->
</div><!-- /.admin-shell -->

<script src="<?= e(asset_url('assets/vendor/bootstrap/bootstrap.bundle.min.js')) ?>"></script>
<script src="<?= e(asset_url('assets/js/app.js')) ?>"></script>
<script>
(function () {
    const apiBase = <?= json_encode(url('admin/stats-api.php')) ?>;
    const fmt = function (n) { return Number(n || 0).toLocaleString('en-IN'); };

    const updateText = function (selector, newVal) {
        const formatted = fmt(newVal);
        document.querySelectorAll(selector).forEach(function (el) {
            if (el.textContent.trim() !== formatted) {
                el.textContent = formatted;
                el.classList.remove('realtime-flash');
                void el.offsetWidth;
                el.classList.add('realtime-flash');
            }
        });
    };

    const pollStats = function () {
        const dealIdSet = new Set();
        document.querySelectorAll('[data-deal-clicks]').forEach(function (el) {
            const id = parseInt(el.getAttribute('data-deal-clicks') || '0', 10);
            if (id > 0) dealIdSet.add(id);
        });

        const url = dealIdSet.size > 0
            ? apiBase + '?ids=' + Array.from(dealIdSet).join(',')
            : apiBase;

        fetch(url, { credentials: 'same-origin', cache: 'no-store' })
            .then(function (res) { return res.ok ? res.json() : null; })
            .then(function (data) {
                if (!data || !data.success) return;
                updateText('[data-realtime-total-clicks]', data.total_clicks);
                updateText('[data-realtime-today-clicks]', data.today_clicks);
                updateText('[data-realtime-pending-count]', data.pending_count);
                updateText('[data-realtime-approved-today]', data.approved_today);

                if (data.deals && typeof data.deals === 'object') {
                    Object.keys(data.deals).forEach(function (id) {
                        const row = data.deals[id];
                        updateText('[data-deal-clicks="' + id + '"]', row.clicks);
                        updateText('[data-deal-views="' + id + '"]', row.views);
                    });
                }
            })
            .catch(function () {});
    };

    setInterval(pollStats, 3000);
})();
</script>
</body>
</html>
