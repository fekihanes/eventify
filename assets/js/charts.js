(() => {
    'use strict';

    const initCharts = () => {
        const dataElement = document.getElementById('chart-data');
        if (!dataElement || typeof window.Chart === 'undefined') {
            return;
        }

        let charts;
        try {
            charts = JSON.parse(dataElement.textContent || '{}');
        } catch (error) {
            console.error('Invalid chart data', error);
            return;
        }

        const Chart = window.Chart;
        Chart.defaults.font.family = "'Plus Jakarta Sans', ui-sans-serif, system-ui, sans-serif";
        Chart.defaults.color = '#64748b';
        Chart.defaults.plugins.legend.labels.usePointStyle = true;
        Chart.defaults.plugins.legend.labels.boxWidth = 8;

        const palette = ['#6d4aff', '#ff7a45', '#10b981', '#0ea5e9', '#f59e0b', '#ec4899', '#8b5cf6', '#14b8a6', '#ef4444', '#6366f1'];
        const gridColor = 'rgba(148, 163, 184, 0.18)';
        const tooltipOptions = {
            backgroundColor: '#0f172a',
            padding: 10,
            cornerRadius: 10,
            displayColors: false,
        };

        const numeric = (values) => (Array.isArray(values) ? values.map((value) => Number(value) || 0) : []);
        const labels = (source) => (Array.isArray(source?.labels) ? source.labels : []);

        const lineCanvas = document.getElementById('chart-registrations-month');
        if (lineCanvas && charts.registrationsPerMonth) {
            new Chart(lineCanvas, {
                type: 'line',
                data: {
                    labels: labels(charts.registrationsPerMonth),
                    datasets: [{
                        label: 'Registrations',
                        data: numeric(charts.registrationsPerMonth.data),
                        borderColor: '#6d4aff',
                        backgroundColor: 'rgba(109, 74, 255, 0.14)',
                        pointBackgroundColor: '#ffffff',
                        pointBorderColor: '#6d4aff',
                        pointBorderWidth: 2,
                        pointRadius: 4,
                        pointHoverRadius: 6,
                        fill: true,
                        tension: 0.35,
                        borderWidth: 3,
                    }],
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: { legend: { display: false }, tooltip: tooltipOptions },
                    scales: {
                        x: { grid: { display: false }, ticks: { maxRotation: 0, autoSkipPadding: 12 } },
                        y: { beginAtZero: true, ticks: { precision: 0 }, grid: { color: gridColor }, border: { display: false } },
                    },
                },
            });
        }

        const barCanvas = document.getElementById('chart-events-category');
        if (barCanvas && charts.eventsPerCategory) {
            new Chart(barCanvas, {
                type: 'bar',
                data: {
                    labels: labels(charts.eventsPerCategory),
                    datasets: [{
                        label: 'Events',
                        data: numeric(charts.eventsPerCategory.data),
                        backgroundColor: palette.map((color) => `${color}cc`),
                        borderRadius: 8,
                        borderSkipped: false,
                        maxBarThickness: 42,
                    }],
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: { legend: { display: false }, tooltip: tooltipOptions },
                    scales: {
                        x: { grid: { display: false } },
                        y: { beginAtZero: true, ticks: { precision: 0 }, grid: { color: gridColor }, border: { display: false } },
                    },
                },
            });
        }

        const doughnutCanvas = document.getElementById('chart-registrations-category');
        if (doughnutCanvas && charts.registrationsPerCategory) {
            const values = numeric(charts.registrationsPerCategory.data);
            const hasData = values.some((value) => value > 0);
            new Chart(doughnutCanvas, {
                type: 'doughnut',
                data: {
                    labels: hasData ? labels(charts.registrationsPerCategory) : ['No registrations yet'],
                    datasets: [{
                        data: hasData ? values : [1],
                        backgroundColor: hasData ? palette : ['#e2e8f0'],
                        borderColor: '#ffffff',
                        borderWidth: 3,
                        hoverOffset: 6,
                    }],
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    cutout: '62%',
                    plugins: {
                        legend: { position: 'bottom', labels: { padding: 14 } },
                        tooltip: { ...tooltipOptions, displayColors: true, enabled: hasData },
                    },
                },
            });
        }

        const popularCanvas = document.getElementById('chart-popular-events');
        if (popularCanvas && charts.popularEvents) {
            new Chart(popularCanvas, {
                type: 'bar',
                data: {
                    labels: labels(charts.popularEvents),
                    datasets: [{
                        label: 'Registrations',
                        data: numeric(charts.popularEvents.data),
                        backgroundColor: 'rgba(255, 122, 69, 0.85)',
                        hoverBackgroundColor: '#ff7a45',
                        borderRadius: 8,
                        borderSkipped: false,
                        maxBarThickness: 26,
                    }],
                },
                options: {
                    indexAxis: 'y',
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: { legend: { display: false }, tooltip: tooltipOptions },
                    scales: {
                        x: { beginAtZero: true, ticks: { precision: 0 }, grid: { color: gridColor }, border: { display: false } },
                        y: { grid: { display: false } },
                    },
                },
            });
        }
    };

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initCharts);
    } else {
        initCharts();
    }
})();
