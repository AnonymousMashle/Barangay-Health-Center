/* ============================================================
   File: assets/js/reports.js
   Draws the charts on the reports page.
   Each <canvas data-chart='{...}'> carries its own data from the server.
   Needs Chart.js (loaded from the CDN in the page).
   ============================================================ */
document.addEventListener('DOMContentLoaded', function () {
    if (typeof Chart === 'undefined') {
        return;                               // Chart.js did not load (no internet): the tables still show the numbers
    }
    var palette = ['#1565c0', '#43a047', '#fb8c00', '#e53935', '#8e24aa', '#00acc1', '#6d4c41', '#546e7a'];

    document.querySelectorAll('canvas[data-chart]').forEach(function (canvas) {
        var spec;
        try {
            spec = JSON.parse(canvas.getAttribute('data-chart'));
        } catch (error) {
            return;
        }
        var circular = spec.type === 'doughnut' || spec.type === 'pie';

        var datasets = spec.datasets.map(function (dataset, index) {
            var colors = circular
                ? spec.labels.map(function (label, i) { return palette[i % palette.length]; })
                : palette[index % palette.length];
            return Object.assign({ backgroundColor: colors, borderColor: colors }, dataset);
        });

        new Chart(canvas, {
            type: spec.type,
            data: { labels: spec.labels, datasets: datasets },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                indexAxis: spec.horizontal ? 'y' : 'x',
                plugins: { legend: { display: circular || datasets.length > 1 } },
                scales: circular ? {} : {
                    x: { beginAtZero: true, ticks: { precision: 0 } },
                    y: { beginAtZero: true, ticks: { precision: 0 } }
                }
            }
        });
    });
});
