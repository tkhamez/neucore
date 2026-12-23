<template>
<div class="container-fluid">
    <div class="row mb-3 mt-3">
        <div class="col-lg-12">
            <h1>Statistics</h1>
        </div>
    </div>
    <div class="row">
        <div class="col-lg-12">
            <label for="untilPlayerLogins">Until</label>
            <input id="untilPlayerLogins" v-model="untilPlayerLogins" type="text" class="until">,
            <label for="periodsPlayerLogins">Periods</label>
            <input id="periodsPlayerLogins" v-model="periodsPlayerLogins" type="text" class="periods">
            months,
            <a href="#" @click.prevent="csvPlayerLogins">Download CSV</a>
            <div id="statisticsPlayerLogins" role="img" aria-describedby="statisticsPlayerLogins-desc"></div>
            <chart-description id="statisticsPlayerLogins-desc" class="visually-hidden"
                               :rows="csvData.playerLogins"></chart-description>

            <label for="untilTotalMonthlyApp">Until</label>
            <input id="untilTotalMonthlyApp" v-model="untilTotalMonthlyApp" type="text" class="until">,
            <label for="periodsTotalMonthlyApp">Periods</label>
            <input id="periodsTotalMonthlyApp" v-model="periodsTotalMonthlyApp" type="text" class="periods">
            months,
            <a href="#" @click.prevent="csvTotalMonthlyApp">Download CSV</a>
            <div id="statisticsTotalMonthlyApp" role="img" aria-describedby="statisticsTotalMonthlyApp-desc"></div>
            <chart-description id="statisticsTotalMonthlyApp-desc" class="visually-hidden"
                               :rows="csvData.totalMonthlyApp"></chart-description>

            <label for="untilMonthlyAppRequests">Until</label>
            <input id="untilMonthlyAppRequests" v-model="untilMonthlyAppRequests" type="text" class="until">,
            <label for="periodsMonthlyAppRequests">Periods</label>
            <input id="periodsMonthlyAppRequests" v-model="periodsMonthlyAppRequests" type="text" class="periods">
            months,
            <a href="#" @click.prevent="csvMonthlyAppRequests">Download CSV</a>
            <div id="statisticsMonthlyAppRequests" role="img" aria-describedby="statisticsMonthlyAppRequests-desc"></div>
            <chart-description id="statisticsMonthlyAppRequests-desc" class="visually-hidden"
                               :rows="csvData.monthlyAppRequests"></chart-description>

            <label for="untilTotalDailyApp">Until</label>
            <input id="untilTotalDailyApp" v-model="untilTotalDailyApp" type="text" class="until">,
            <label for="periodsTotalDailyApp">Periods</label>
            <input id="periodsTotalDailyApp" v-model="periodsTotalDailyApp" type="text" class="periods">
            weeks,
            <a href="#" @click.prevent="csvTotalDailyApp">Download CSV</a>
            <div id="statisticsTotalDailyApp" role="img" aria-describedby="statisticsTotalDailyApp-desc"></div>
            <chart-description id="statisticsTotalDailyApp-desc" class="visually-hidden"
                               :rows="csvData.totalDailyApp"></chart-description>

            <label for="untilHourlyAppRequests">Until</label>
            <input id="untilHourlyAppRequests" v-model="untilHourlyAppRequests" type="text" class="until">,
            <label for="periodsHourlyAppRequests">Periods</label>
            <input id="periodsHourlyAppRequests" v-model="periodsHourlyAppRequests" type="text" class="periods">
            days,
            <a href="#" @click.prevent="csvHourlyAppRequests">Download CSV</a>
            <div id="statisticsHourlyAppRequests" role="img" aria-describedby="statisticsHourlyAppRequests-desc"></div>
            <chart-description id="statisticsHourlyAppRequests-desc" class="visually-hidden"
                               :rows="csvData.hourlyAppRequests"></chart-description>
        </div>
    </div>
</div>
</template>

<script>
import {apis, callApi} from "../../classes/NeucoreApi";
import ChartDescription from "../../components/ChartDescription.vue";
import * as echarts from 'echarts/core';
import {LineChart} from 'echarts/charts';
import {
    TitleComponent,
    TooltipComponent,
    GridComponent,
    LegendComponent,
    ToolboxComponent,
    AxisPointerComponent
} from 'echarts/components';
import {CanvasRenderer} from 'echarts/renderers';

echarts.use([
    LineChart,
    TitleComponent,
    TooltipComponent,
    GridComponent,
    LegendComponent,
    ToolboxComponent,
    AxisPointerComponent,
    CanvasRenderer
]);

export default {
    components: {
        ChartDescription,
    },

    data() {
        return {
            charts: {},
            periodsPlayerLogins: 12,
            periodsTotalMonthlyApp: 12,
            periodsMonthlyAppRequests: 12,
            periodsTotalDailyApp: 4,
            periodsHourlyAppRequests: 7,
            untilPlayerLogins: null,
            untilTotalMonthlyApp: null,
            untilMonthlyAppRequests: null,
            untilTotalDailyApp: null,
            untilHourlyAppRequests: null,
            csvData: {
                playerLogins: [],
                totalMonthlyApp: [],
                monthlyAppRequests: [],
                totalDailyApp: [],
                hourlyAppRequests: [],
            },
        }
    },

    mounted() {
        window.scrollTo(0, 0);

        window.addEventListener('resize', () => {
            for (const prop in this.charts) { // for...of does not work here
                this.charts[prop].resize();
            }
        });

        const now = new Date();
        this.untilPlayerLogins = `${now.getUTCFullYear()}-${now.getUTCMonth() + 1}`;
        this.untilTotalMonthlyApp = `${now.getUTCFullYear()}-${now.getUTCMonth() + 1}`;
        this.untilMonthlyAppRequests = `${now.getUTCFullYear()}-${now.getUTCMonth() + 1}`;
        this.untilTotalDailyApp = `${now.getUTCFullYear()}-${now.getUTCMonth() + 1}-${now.getUTCDate()}`;
        this.untilHourlyAppRequests =
            `${now.getUTCFullYear()}-${now.getUTCMonth() + 1}-${now.getUTCDate()} ${now.getUTCHours()}`;
    },

    unmounted() {
        for (const id in this.charts) {
            this.charts[id].dispose();
        }
    },

    watch: {
        periodsPlayerLogins() {
            getPlayerLoginsData(this);
        },
        periodsTotalMonthlyApp() {
            getTotalMonthlyAppData(this);
        },
        periodsMonthlyAppRequests() {
            getMonthlyAppRequestsData(this);
        },
        periodsTotalDailyApp() {
            getTotalDailyAppData(this);
        },
        periodsHourlyAppRequests() {
            getHourlyAppRequestsData(this)
        },
        untilPlayerLogins() {
            getPlayerLoginsData(this);
        },
        untilTotalMonthlyApp() {
            getTotalMonthlyAppData(this)
        },
        untilMonthlyAppRequests() {
            getMonthlyAppRequestsData(this)
        },
        untilTotalDailyApp() {
            getTotalDailyAppData(this)
        },
        untilHourlyAppRequests() {
            getHourlyAppRequestsData(this)
        },
    },

    methods: {
        csvPlayerLogins() {
            csvDownload(this.csvData.playerLogins, 'player-logins');
        },
        csvTotalMonthlyApp() {
            csvDownload(this.csvData.totalMonthlyApp, 'app-requests-monthly-total');
        },
        csvMonthlyAppRequests() {
            csvDownload(this.csvData.monthlyAppRequests, 'app-requests-monthly');
        },
        csvTotalDailyApp() {
            csvDownload(this.csvData.totalDailyApp, 'app-requests-daily-total');
        },
        csvHourlyAppRequests() {
            csvDownload(this.csvData.hourlyAppRequests, 'app-requests-hourly');
        },
    }
}

function getPlayerLoginsData(vm) {
    callApi(apis.statistics.statisticsPlayerLogins.bind(apis.statistics),
        {until: vm.untilPlayerLogins, periods: vm.periodsPlayerLogins})
        .then(data => {
            chartPlayerLogins(vm, data.reverse());
        })
        .catch(() => {
        });
}

function getTotalMonthlyAppData(vm) {
    callApi(apis.statistics.statisticsTotalMonthlyAppRequests.bind(apis.statistics),
        {until: vm.untilTotalMonthlyApp, periods: vm.periodsTotalMonthlyApp})
        .then(data => {
            chartTotalMonthlyApp(vm, data.reverse());
        })
        .catch(() => {
        });
}

function getMonthlyAppRequestsData(vm) {
    callApi(apis.statistics.statisticsMonthlyAppRequests.bind(apis.statistics),
        {until: vm.untilMonthlyAppRequests, periods: vm.periodsMonthlyAppRequests})
        .then(data => {
            chartAppRequests(vm, data.reverse(), 'App requests, monthly', 'months', 'statisticsMonthlyAppRequests');
        })
        .catch(() => {
        });
}

function getTotalDailyAppData(vm) {
    callApi(apis.statistics.statisticsTotalDailyAppRequests.bind(apis.statistics),
        {until: vm.untilTotalDailyApp, periods: vm.periodsTotalDailyApp})
        .then(data => {
            chartTotalDailyApp(vm, data.reverse());
        })
        .catch(() => {
        });
}

function getHourlyAppRequestsData(vm) {
    callApi(apis.statistics.statisticsHourlyAppRequests.bind(apis.statistics),
        {until: vm.untilHourlyAppRequests, periods: vm.periodsHourlyAppRequests})
        .then(data => {
            chartAppRequests(vm, data.reverse(), 'App requests, hourly', 'hours', 'statisticsHourlyAppRequests');
        })
        .catch(() => {
        });
}

const chartOption = {
    title: {
        text: '',
    },
    tooltip: {
        trigger: 'axis',
        renderMode: 'richText',
    },
    grid: {
        left: 80,
        right: 10,
        bottom: 60,
    },
    legend: {
        bottom: 5,
        data: [],
    },
    toolbox: { feature: { saveAsImage: {} } },
    xAxis: {
        type: 'category',
        data: [],
    },
    yAxis: { type: 'value' },
    series: [],
};

const chartSeries = {
    name: '',
    type: 'line',
    data: [],
}

function copyObjectData(object) {
    return JSON.parse(JSON.stringify(object));
}

function chartPlayerLogins(vm, items) {
    const totalLogins = 'Total logins';
    const uniqueLogins = 'Unique logins';

    const options = copyObjectData(chartOption);
    options.title.text = 'Player logins, monthly';
    options.series.push(copyObjectData(chartSeries));
    options.series.push(copyObjectData(chartSeries));
    options.legend.data = [totalLogins, uniqueLogins];
    options.series[0].name = totalLogins;
    options.series[1].name = uniqueLogins;

    vm.csvData.playerLogins = [['Month', totalLogins, uniqueLogins]];

    for (const data of items) {
        const yearMonth = `${data.year}-${data.month}`;

        options.xAxis.data.push(yearMonth);
        options.series[0].data.push(data.total_logins);
        options.series[1].data.push(data.unique_logins);

        vm.csvData.playerLogins.push([yearMonth, data.total_logins, data.unique_logins]);
    }

    initChart(vm, 'statisticsPlayerLogins', options);
}

function chartTotalMonthlyApp(vm, items) {
    const requests = 'Requests';

    const options = copyObjectData(chartOption);
    options.title.text = 'App requests, monthly total';
    options.series.push(copyObjectData(chartSeries));
    options.series[0].name = requests;

    vm.csvData.totalMonthlyApp = [['Month', requests]];

    for (const data of items) {
        const yearMonth = `${data.year}-${data.month}`;

        options.xAxis.data.push(yearMonth);
        options.series[0].data.push(data.requests);

        vm.csvData.totalMonthlyApp.push([yearMonth, data.requests]);
    }

    initChart(vm, 'statisticsTotalMonthlyApp', options);
}

function chartAppRequests(vm, items, title, ticks, chartId) {
    let options = copyObjectData(chartOption);
    options.title.text = title;

    const csvRowOne = [];
    if (ticks === 'months') {
        csvRowOne[0] = 'Month';
    } else {
        csvRowOne[0] = 'Hour';
    }
    const csvDataColOne = [];
    const csvDataRequests = [];

    const appToSeries = {};
    const ticksToData = {};
    let nextSeries = -1;
    let nextData = -1;
    for (const data of items) {
        let ident; // = label
        if (ticks === 'months') {
            ident = `${data.year}-${data.month}`;
        } else if (ticks === 'hours') {
            ident = `${data.year}-${data.month}-${data.day_of_month} ${data.hour} h`;
        } else {
            return;
        }

        // Note: the data is ordered by date (time) ascending

        // get current series and data index
        if (!appToSeries.hasOwnProperty(data.app_id)) {
            nextSeries ++;
            appToSeries[data.app_id] = nextSeries;
        }
        if (!ticksToData.hasOwnProperty(ident)) {
            nextData ++;
            ticksToData[ident] = nextData;
        }
        const seriesIndex = appToSeries[data.app_id];
        const dataIndex = ticksToData[ident];

        // add axis labels
        if (options.xAxis.data.length - 1 < dataIndex) {
            options.xAxis.data.push(ident);
        }

        // create new series and data if missing
        if (options.series.length - 1 < seriesIndex) {
            options.series.push(copyObjectData(chartSeries));
            options.legend.data.push(data.app_name);
            options.series[seriesIndex].name = data.app_name;
            csvRowOne[seriesIndex+1] = data.app_name;
        }
        if (options.series[seriesIndex].data.length + 1 < dataIndex) {
            options.series[seriesIndex].data.push(null);
        }

        options.series[seriesIndex].data[dataIndex] = data.requests;

        csvDataColOne[dataIndex] = ident;
        if (!csvDataRequests[dataIndex]) {
            csvDataRequests[dataIndex] = [];
        }
        csvDataRequests[dataIndex][seriesIndex] = data.requests;
    }

    const csvRows = [csvRowOne];
    for (let idx = 0; idx < csvDataColOne.length; idx++) {
        csvRows.push([csvDataColOne[idx]].concat(csvDataRequests[idx]));
    }
    if (ticks === 'months') {
        vm.csvData.monthlyAppRequests = csvRows;
    } else {
        vm.csvData.hourlyAppRequests = csvRows;
    }

    options.grid.bottom = calculateBottonMargin(chartId, options);

    initChart(vm, chartId, options);
}

function chartTotalDailyApp(vm, items) {
    const requests = 'Requests';

    const options = copyObjectData(chartOption);

    options.title.text = 'App requests, daily total';
    options.series.push(copyObjectData(chartSeries));
    options.series[0].name = requests;

    vm.csvData.totalDailyApp = [['Day', requests]];

    for (const data of items) {
        const yearMonthDay = `${data.year}-${data.month}-${data.day_of_month}`;

        options.xAxis.data.push(yearMonthDay);
        options.series[0].data.push(data.requests);

        vm.csvData.totalDailyApp.push([yearMonthDay, data.requests]);
    }

    initChart(vm, 'statisticsTotalDailyApp', options);
}

function initChart(vm, id, options) {
    if (vm.charts[id]) {
        vm.charts[id].dispose();
    }
    const chart = echarts.init(
        document.getElementById(id),
        document.documentElement.getAttribute('data-bs-theme') === 'dark' ? 'dark' : 'light',
        { renderer: 'canvas' }
    );
    chart.setOption(options, true);
    vm.charts[id] = chart;
}

/**
 * Calculate bottom margin based on needed width for all labels.
 */
function calculateBottonMargin(chartId, options) {
    let labelCharacters = 0;
    let numLabels = 0;
    options.series.map((key) => {
        numLabels ++;
        labelCharacters += key.name.length;
    });
    const neededPixel = (numLabels * 40) + (labelCharacters * 6) + 50; // one character = ~3-6 pixel
    const hasPixel = document.getElementById(chartId).offsetWidth;
    const neededRows = Math.ceil(neededPixel / hasPixel);
    return 40 + (20 * neededRows);
}

function csvDownload(data, name) {
    const csvRows = [];
    for (const dataRow of data) {
        const csvRow = [];
        for (let dataCell of dataRow) {
            let cellValue = dataCell === undefined ? '' : dataCell;
            csvRow.push('"' + cellValue.toString().replaceAll('"', '""') + '"');
        }
        csvRows.push(csvRow.join(','))
    }
    const csvString = csvRows.join('\r\n');

    const a = document.createElement('a');
    a.href = 'data:attachment/csv,' + encodeURI(csvString);
    a.target = '_blank';
    a.download = `${name}.csv`;
    a.style.display = 'none';
    document.body.appendChild(a);
    a.click();
    a.remove();
}
</script>

<style scoped>
    #statisticsPlayerLogins,
    #statisticsTotalMonthlyApp,
    #statisticsMonthlyAppRequests,
    #statisticsTotalDailyApp,
    #statisticsHourlyAppRequests {
        width: 100%;
        height: 400px;
    }
    #statisticsPlayerLogins,
    #statisticsTotalMonthlyApp,
    #statisticsMonthlyAppRequests,
    #statisticsTotalDailyApp {
        margin-bottom: 30px;
    }

    label {
        margin-right: 3px;
    }

    input.periods {
        width: 50px;
    }
    input.until {
        width: 120px;
    }
</style>
