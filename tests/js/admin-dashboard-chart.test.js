import assert from 'node:assert/strict';
import test from 'node:test';
import { drawChart } from '../../resources/js/alpine/components/admin/dashboard-chart.js';

class StubChart {
    constructor(canvas, config) {
        this.canvas = canvas;
        this.config = config;
    }
}

const canvas = { id: 'chart' };
const points = [{ time: '10:00', count: 4, value: 12.5 }, { time: '11:00', count: 7, value: 80 }];

test('a count chart plots item.count on a whole-number y axis', () => {
    const chart = drawChart(StubChart, canvas, 'bar', 'Downloads', points, 'rgba(34,197,94,0.7)', 'rgba(34,197,94,1)', false);
    assert.equal(chart.canvas, canvas);
    assert.equal(chart.config.type, 'bar');
    assert.deepEqual(chart.config.data.labels, ['10:00', '11:00']);
    const [dataset] = chart.config.data.datasets;
    assert.deepEqual(dataset.data, [4, 7]);
    assert.equal(dataset.label, 'Downloads');
    assert.equal(dataset.borderWidth, 1);
    assert.equal(dataset.fill, false);
    assert.deepEqual(chart.config.options.scales.y, { beginAtZero: true, ticks: { precision: 0 } });
    assert.equal(drawChart(StubChart, canvas, 'line', 'Hits', points, 'a', 'b', true).config.data.datasets[0].borderWidth, 2);
});

test('a percent chart plots item.value as a filled line on a 0-100 y axis labelled with %', () => {
    const chart = drawChart(StubChart, canvas, 'line', 'CPU Usage %', points, 'rgba(249,115,22,0.2)', 'rgba(249,115,22,1)', true, true);
    assert.equal(chart.config.type, 'line');
    const [dataset] = chart.config.data.datasets;
    assert.deepEqual(dataset.data, [12.5, 80]);
    assert.equal(dataset.borderWidth, 2);
    assert.equal(dataset.fill, true);
    assert.equal(dataset.tension, 0.4);
    const { y } = chart.config.options.scales;
    assert.equal(y.max, 100);
    assert.equal(y.beginAtZero, true);
    assert.equal(y.ticks.precision, undefined);
    assert.equal(y.ticks.callback(40), '40%');
    assert.deepEqual(chart.config.options.plugins, { legend: { display: false } });
});
