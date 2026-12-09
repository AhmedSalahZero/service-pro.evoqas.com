import { describe, it, expect, beforeEach } from 'vitest'
import { restyleChart, zlLight, isLightTheme } from '@/utils/chartTheme.js'

function makeChart() {
  const host = document.createElement('div'); host.className = 'zl-skin'
  const canvas = document.createElement('canvas'); host.appendChild(canvas); document.body.appendChild(host)
  return {
    canvas,
    config: { options: {
      plugins: { legend: { labels: { color: '#F1F5F9', font: { size: 11 } } } },
      scales: {
        x: { ticks: { color: '#94B8D0' }, grid: { color: '#1B3558' } },
        y2: { position: 'right', ticks: { color: '#34d399' }, grid: { drawOnChartArea: false } },
      },
    } },
  }
}

describe('chart light theme', () => {
  beforeEach(() => { document.documentElement.setAttribute('data-theme', 'dark') })

  it('zlLight picks by theme', () => {
    expect(zlLight('d', 'l')).toBe('d')
    document.documentElement.setAttribute('data-theme', 'light')
    expect(isLightTheme()).toBe(true)
    expect(zlLight('d', 'l')).toBe('l')
  })

  it('light: blue legend, soft thin grid, readable ticks', () => {
    document.documentElement.setAttribute('data-theme', 'light')
    const c = makeChart(); restyleChart(c)
    const o = c.config.options
    expect(o.plugins.legend.labels.color).toBe('#2158D6')
    expect(o.plugins.legend.labels.font.size).toBe(11)
    expect(o.scales.x.grid.color).toBe('rgba(16,40,100,0.07)')
    expect(o.scales.x.grid.lineWidth).toBe(1)
    expect(o.scales.x.ticks.color).toBe('#44546F')
    expect(o.scales.y2.ticks.color).toBe('#168A4A')
    expect(o.scales.y2.grid.drawOnChartArea).toBe(false)
  })

  it('dark: original colours are restored exactly', () => {
    document.documentElement.setAttribute('data-theme', 'light')
    const c = makeChart(); restyleChart(c)
    document.documentElement.setAttribute('data-theme', 'dark'); restyleChart(c)
    const o = c.config.options
    expect(o.plugins.legend.labels.color).toBe('#F1F5F9')
    expect(o.scales.x.grid.color).toBe('#1B3558')
    expect(o.scales.x.ticks.color).toBe('#94B8D0')
    expect(o.scales.y2.ticks.color).toBe('#34d399')
  })

  it('legend items with their own fixed text colour are recoloured, and restored in dark', () => {
    document.documentElement.setAttribute('data-theme', 'light')
    const c = makeChart()
    const original = () => [{ text: 'A 10%', fontColor: '#94B8D0' }]
    c.config.options.plugins.legend.labels.generateLabels = original
    restyleChart(c)
    expect(c.config.options.plugins.legend.labels.generateLabels({})[0].fontColor).toBe('#2158D6')
    document.documentElement.setAttribute('data-theme', 'dark'); restyleChart(c)
    expect(c.config.options.plugins.legend.labels.generateLabels).toBe(original)
  })

  it('charts outside the light skin are left alone', () => {
    document.documentElement.setAttribute('data-theme', 'light')
    const c = makeChart(); c.canvas.parentElement.className = ''
    restyleChart(c)
    expect(c.config.options.plugins.legend.labels.color).toBe('#F1F5F9')
  })
})
