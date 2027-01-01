/**
 * The admin dashboard's history chart, kept free of any Alpine or Chart.js import so it can be
 * exercised headlessly: `Chart` is the constructor dashboard.js imports from chart.js.
 *
 * A count chart plots each point's `count` on a whole-number axis; a percent chart plots its
 * `value` on a 0-100 axis labelled with %.
 */
export function drawChart(Chart, canvas, type, label, data, backgroundColor, borderColor, fill, percent = false) {
    return new Chart(canvas, {
        type,
        data: {
            labels: data.map(item => item.time),
            datasets: [{
                label,
                data: data.map(item => (percent ? item.value : item.count)),
                backgroundColor,
                borderColor,
                borderWidth: type === 'bar' ? 1 : 2,
                fill,
                tension: 0.4,
            }],
        },
        options: {
            responsive: true,
            maintainAspectRatio: true,
            scales: {
                y: percent
                    ? { beginAtZero: true, max: 100, ticks: { callback: value => value + '%' } }
                    : { beginAtZero: true, ticks: { precision: 0 } },
            },
            plugins: { legend: { display: false } },
        },
    });
}
