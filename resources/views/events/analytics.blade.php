<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Event analytics</title>
    <script src="https://cdn.jsdelivr.net/npm/echarts@5/dist/echarts.min.js"></script>
    <style>
        body {
            margin: 0;
            font-family: "Segoe UI", arial, sans-serif;
            background-color: #f7f9fc;
            color: #1f2933;
        }

        .container {
            max-width: 1100px;
            margin: 0 auto;
            padding: 24px;
        }

        h1 {
            margin-top: 0;
            font-size: 28px;
            font-weight: 600;
        }

        .section-heading {
            margin: 32px 0 16px;
            font-size: 20px;
            font-weight: 600;
            color: #1f2933;
        }

        .filters {
            display: flex;
            flex-wrap: wrap;
            gap: 16px;
            align-items: flex-end;
            margin-bottom: 24px;
            padding: 16px;
            background: #fff;
            border-radius: 12px;
            box-shadow: 0 10px 25px rgba(15, 23, 42, 0.08);
        }

        .filters .field {
            display: flex;
            flex-direction: column;
            gap: 6px;
        }

        .filters label {
            font-size: 13px;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.04em;
            color: #52606d;
        }

        .filters input[type="date"] {
            padding: 8px 10px;
            border: 1px solid #d2d6dc;
            border-radius: 8px;
            font-size: 14px;
            color: #1f2933;
            background: #fdfdff;
        }

        .filters button {
            padding: 10px 18px;
            border: none;
            border-radius: 8px;
            background: #2563eb;
            color: #fff;
            font-size: 14px;
            font-weight: 600;
            cursor: pointer;
            transition: background 0.2s ease;
        }

        .filters button:hover {
            background: #1d4ed8;
        }

        #hourly-events-chart,
        #events-chart,
        #unique-users-chart,
        #level-distribution-chart {
            height: 520px;
            background: #fff;
            border-radius: 12px;
            box-shadow: 0 16px 40px rgba(15, 23, 42, 0.12);
        }

        #events-chart,
        #unique-users-chart,
        #level-distribution-chart {
            margin-top: 16px;
        }

        .empty-state {
            display: flex;
            align-items: center;
            justify-content: center;
            height: 520px;
            background: #fff;
            border-radius: 12px;
            box-shadow: 0 16px 40px rgba(15, 23, 42, 0.12);
            font-size: 16px;
            color: #4b5563;
        }
    </style>
</head>
<body>
    <div class="container">
        <h1>User timeline analytics</h1>

        <form method="GET" class="filters">
            <div class="field">
                <label for="from">Start date </label>
                <input id="from" type="date" name="from" value="{{ $filters['from'] }}">
            </div>
            <div class="field">
                <label for="to">End date</label>
                <input id="to" type="date" name="to" value="{{ $filters['to'] }}">
            </div>
            <button type="submit">Apply</button>
        </form>

        <h2 class="section-heading">Hourly event volume</h2>
        <div id="hourly-events-chart" @if(!count($chartData['hourly_counts']['labels'])) style="display:none" @endif></div>
        @if(!count($chartData['hourly_counts']['labels']))
            <div class="empty-state">No data for the selected period.</div>
        @endif

        <h2 class="section-heading">Timeline by user</h2>
        <div id="events-chart" @if(!count($chartData['series'])) style="display:none" @endif></div>
        @if(!count($chartData['series']))
            <div class="empty-state">No timeline data for the selected period.</div>
        @endif

        <h2 class="section-heading">Daily unique users</h2>
        <div id="unique-users-chart"></div>

        <h2 class="section-heading">Max level distribution</h2>
        <div id="level-distribution-chart"></div>
    </div>

    <script>
        (function () {
            const hourlyCounts = @json($chartData['hourly_counts']);
            const series = @json($chartData['series']);
            const dailyUnique = @json($chartData['daily_unique']);
            const levelDistribution = @json($chartData['level_distribution']);

            if (hourlyCounts.labels.length) {
                const hourlyChartEl = document.getElementById('hourly-events-chart');
                const hourlyChart = echarts.init(hourlyChartEl);
                const hourlyOption = {
                    tooltip: {
                        trigger: 'axis',
                        axisPointer: { type: 'shadow' },
                    },
                    grid: {
                        left: '3%',
                        right: '4%',
                        bottom: '8%',
                        containLabel: true,
                    },
                    xAxis: {
                        type: 'category',
                        data: hourlyCounts.labels,
                        name: 'Hour',
                        nameLocation: 'middle',
                        nameGap: 30,
                    },
                    yAxis: {
                        type: 'value',
                        name: 'Events',
                        minInterval: 1,
                    },
                    series: [{
                        name: 'Events',
                        type: 'bar',
                        data: hourlyCounts.counts,
                        itemStyle: { color: '#6366f1' },
                    }],
                };

                hourlyChart.setOption(hourlyOption);
                window.addEventListener('resize', function () {
                    hourlyChart.resize();
                });
            }

            if (series.length) {
                const chartEl = document.getElementById('events-chart');
                const chart = echarts.init(chartEl);

                const option = {
                    tooltip: {
                        trigger: 'axis',
                        axisPointer: { type: 'cross' },
                        formatter: function (items) {
                            if (!items.length) {
                                return '';
                            }

                            const first = items[0];
                            const date = new Date(first.value[0]);
                            const title = date.toLocaleString();
                            const rows = items.map(function (item) {
                                return item.marker + ' ' + item.seriesName + ': level ' + item.value[1];
                            }).join('<br>');

                            return title + '<br>' + rows;
                        },
                    },
                    legend: { show: false },
                    grid: {
                        left: '3%',
                        right: '4%',
                        bottom: '8%',
                        containLabel: true,
                    },
                    xAxis: {
                        type: 'time',
                        boundaryGap: false,
                        name: 'Time',
                        nameLocation: 'middle',
                        nameGap: 30,
                    },
                    yAxis: {
                        type: 'value',
                        name: 'Level',
                        minInterval: 1,
                    },
                    series: series,
                };

                chart.setOption(option);
                window.addEventListener('resize', function () {
                    chart.resize();
                });
            }

            const uniqueChartEl = document.getElementById('unique-users-chart');

            if (dailyUnique.dates.length) {
                const uniqueChart = echarts.init(uniqueChartEl);
                const uniqueOption = {
                    tooltip: {
                        trigger: 'axis',
                        axisPointer: { type: 'shadow' },
                    },
                    grid: {
                        left: '3%',
                        right: '4%',
                        bottom: '8%',
                        containLabel: true,
                    },
                    xAxis: {
                        type: 'category',
                        data: dailyUnique.dates,
                        name: 'Date',
                        nameLocation: 'middle',
                        nameGap: 30,
                    },
                    yAxis: {
                        type: 'value',
                        name: 'Unique users',
                        minInterval: 1,
                    },
                    series: [{
                        name: 'Unique users',
                        type: 'bar',
                        data: dailyUnique.counts,
                        itemStyle: {
                            color: '#2563eb',
                        },
                    }],
                };

                uniqueChart.setOption(uniqueOption);
                window.addEventListener('resize', function () {
                    uniqueChart.resize();
                });
            } else {
                uniqueChartEl.style.display = 'none';
            }

            const levelChartEl = document.getElementById('level-distribution-chart');

            if (levelDistribution.levels.length) {
                const levelChart = echarts.init(levelChartEl);
                const levelOption = {
                    tooltip: {
                        trigger: 'axis',
                        axisPointer: { type: 'shadow' },
                        formatter: function (params) {
                            if (!params.length) {
                                return '';
                            }

                            const item = params[0];
                            const percentage = levelDistribution.percentages[item.dataIndex] ?? 0;
                            return 'Level ' + item.name + '<br>' +
                                'Players: ' + item.value + '<br>' +
                                'Percentage: ' + percentage + '%';
                        },
                    },
                    grid: {
                        left: '3%',
                        right: '4%',
                        bottom: '8%',
                        containLabel: true,
                    },
                    xAxis: {
                        type: 'category',
                        data: levelDistribution.levels,
                        name: 'Max level reached',
                        nameLocation: 'middle',
                        nameGap: 30,
                    },
                    yAxis: {
                        type: 'value',
                        name: 'Players',
                        minInterval: 1,
                    },
                    series: [{
                        name: 'Players',
                        type: 'bar',
                        data: levelDistribution.counts,
                        itemStyle: {
                            color: '#10b981',
                        },
                        label: {
                            show: true,
                            position: 'top',
                            formatter: function (item) {
                                const percentage = levelDistribution.percentages[item.dataIndex] ?? 0;
                                return percentage + '%';
                            },
                        },
                    }],
                };

                levelChart.setOption(levelOption);
                window.addEventListener('resize', function () {
                    levelChart.resize();
                });
            } else {
                levelChartEl.style.display = 'none';
            }
        })();
    </script>
</body>
</html>
