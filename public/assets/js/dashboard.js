const labels7 = window.dashboardData.labels7 || [];
const labelP7 = window.dashboardData.labelP7 || [];
const showPrediction = window.dashboardData.showPrediction !== false;
const allLabels = showPrediction ? [...labels7, ...labelP7] : labels7;

const aktualMasuk  = window.dashboardData.aktualMasuk || [];
const aktualKeluar = window.dashboardData.aktualKeluar || [];
const predMasuk    = window.dashboardData.predMasuk || [];
const predKeluar   = window.dashboardData.predKeluar || [];

const dAktualMasuk  = showPrediction ? [...aktualMasuk,  ...Array(7).fill(null)] : aktualMasuk;
const dAktualKeluar = showPrediction ? [...aktualKeluar, ...Array(7).fill(null)] : aktualKeluar;
const dPredMasuk    = [...Array(6).fill(null), aktualMasuk[6], ...predMasuk];
const dPredKeluar   = [...Array(6).fill(null), aktualKeluar[6], ...predKeluar];

const canvas = document.getElementById('chartPrediksi');
if (canvas) {
  const ctx = canvas.getContext('2d');

  const shadePlugin = {
    id: 'shade',
    beforeDraw(chart) {
      if (!showPrediction) return;
      const {ctx: c, chartArea: {right, top, bottom}, scales: {x}} = chart;
      const xStart = x.getPixelForValue(7);
      c.save();
      c.fillStyle = 'rgba(226,232,240,0.35)';
      c.fillRect(xStart, top, right - xStart, bottom - top);
      c.restore();
    }
  };

  const datasets = [
    {
      label: 'Masuk Aktual',
      data: dAktualMasuk,
      borderColor: '#0ea5e9',
      backgroundColor: 'rgba(14,165,233,.10)',
      borderWidth: 2, pointRadius: 4, tension: .3, fill: true,
      spanGaps: false
    },
    {
      label: 'Keluar Aktual',
      data: dAktualKeluar,
      borderColor: '#f59e0b',
      backgroundColor: 'rgba(245,158,11,.10)',
      borderWidth: 2, pointRadius: 4, tension: .3, fill: true,
      spanGaps: false
    }
  ];

  if (showPrediction) {
    datasets.splice(1, 0,
      {
        label: 'Prediksi Masuk',
        data: dPredMasuk,
        borderColor: '#0ea5e9',
        borderDash: [6, 4],
        borderWidth: 2, pointRadius: 4,
        backgroundColor: 'transparent',
        tension: .3, spanGaps: false
      }
    );
    datasets.push({
      label: 'Prediksi Keluar',
      data: dPredKeluar,
      borderColor: '#f59e0b',
      borderDash: [6, 4],
      borderWidth: 2, pointRadius: 4,
      backgroundColor: 'transparent',
      tension: .3, spanGaps: false
    });
  }

  new Chart(ctx, {
    type: 'line',
    plugins: [shadePlugin],
    data: {
      labels: allLabels,
      datasets
    },
    options: {
      responsive: true,
      animation: {
        duration: 1200,
        easing: 'easeInOutQuart',
        delay: (ctx) => {
          let delay = 0;
          if (ctx.type === 'data') {
            delay = ctx.dataIndex * 50 + ctx.datasetIndex * 100;
          }
          return delay;
        }
      },
      interaction: { mode: 'index', intersect: false },
      onHover: (event, activeElements) => {
        event.native.target.style.cursor = activeElements.length > 0 ? 'pointer' : 'default';
      },
      plugins: {
        legend: { position: 'top', labels: { font: { size: 12 }, usePointStyle: true, padding: 15 } },
        tooltip: {
          backgroundColor: 'rgba(0, 0, 0, 0.8)',
          padding: 12,
          titleFont: { size: 13, weight: 'bold' },
          bodyFont: { size: 12 },
          borderColor: 'rgba(255, 255, 255, 0.3)',
          borderWidth: 1,
          displayColors: true,
          callbacks: {
            label: ctx => `${ctx.dataset.label}: ${ctx.raw ?? '-'} unit`
          }
        }
      },
      scales: {
        y: {
          beginAtZero: true,
          ticks: { precision: 0 },
          title: { display: true, text: 'Jumlah Unit' },
          grid: { drawBorder: false, color: 'rgba(0, 0, 0, 0.05)' }
        },
        x: {
          title: { display: true, text: 'Tanggal' },
          grid: { drawBorder: false, display: false }
        }
      }
    }
  });
}
