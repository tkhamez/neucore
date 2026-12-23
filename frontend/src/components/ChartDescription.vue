<!--
Text alternative for statistics charts. Renders the chart data as a table that is
visually hidden but accessible to screen readers via aria-describedby.
 -->

<template>
    <table v-if="rows.length > 0">
        <thead>
            <tr>
                <th v-for="header in rows[0]" :key="header">{{ header }}</th>
            </tr>
        </thead>
        <tbody>
            <tr v-for="(row, rowIndex) in rows.slice(1)" :key="rowIndex">
                <td v-for="(cell, cellIndex) in row" :key="cellIndex">{{ cell }}</td>
            </tr>
        </tbody>
    </table>
</template>

<script>
export default {
    props: {
        /**
         * Chart data as 2D array, first row contains the column headers.
         */
        rows: {
            type: Array,
            required: true,
        },
    },
}
</script>
