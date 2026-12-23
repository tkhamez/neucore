<template>
    <div class="container-fluid page-tracking">
        <div class="row mb-3 mt-3">
            <div class="col-lg-12">
                <h1>Member Tracking</h1>

                <div class="input-group">
                    <label for="corporation-select">
                        <span class="input-group-text">Select corporation</span>
                    </label>
                    <select class="form-select" v-model="corporation" id="corporation-select">
                        <option value=""></option>
                        <option v-for="option in corporations" :key="option.id" v-bind:value="option">
                            {{ option.name }} [{{ option.ticker }}]
                        </option>
                    </select>
                </div>
            </div>
        </div>

        <div class="row">
            <div class="col-sm-12 col-md-6 mb-1">
                <label class="small">
                    <input type="text" pattern="[0-9]*" class="form-control form-control-sm input-option"
                           v-model="formOptions.daysInactive">
                    Limit to members who have been <strong>inactive</strong> for x days or longer.
                </label>
            </div>
            <div class="col-sm-12 col-md-6 mb-1">
                <label class="small">
                    <input type="text" pattern="[0-9]*" class="form-control form-control-sm input-option"
                           v-model="formOptions.daysActive">
                    Limit to members who were <strong>active</strong> in the last x days.
                </label>
            </div>
        </div>
        <div class="row">
            <div class="col-sm-12 col-md-6 mb-1">
                <label class="small">
                    <select class="form-select form-select-sm input-option" v-model="formOptions.account">
                        <option></option>
                        <option value="true">with</option>
                        <option value="false">without</option>
                    </select>
                    Limit to members <em>with/without</em> an <strong>account</strong>
                </label>
            </div>
            <div class="col-sm-12 col-md-6 mb-1">
                <label class="small">
                    <select class="form-select form-select-sm input-option" v-model="formOptions.tokenStatus">
                        <option></option>
                        <option value="valid">valid</option>
                        <option value="invalid">invalid</option>
                        <option value="none">no</option>
                    </select>
                    Limit to characters with a <em>valid/invalid/no</em> <strong>token</strong>
                </label>
            </div>
        </div>
        <div class="row">
            <div class="col-sm-12 col-md-6 mb-1">
                <label class="small">
                    <input type="text" pattern="[0-9]*" class="form-control form-control-sm input-option"
                           v-model="formOptions.tokenChanged">
                    Limit to characters whose ESI <strong>token status</strong> has not changed for x days
                </label>
            </div>
            <div class="col-sm-12 col-md-6 mb-1">
                <label class="small">
                    <input type="text" pattern="[0-9]*" class="form-control form-control-sm input-option"
                           v-model="formOptions.mailCount">
                    Limit to characters whose "missing character" <strong>mail count</strong> is greater than or
                    equal to x.
                </label>
            </div>
        </div>

        <div class="row mt-3">
            <div class="col-lg-6">
                <p class="small text-muted">
                    Last update:
                    <span v-if="corporation.trackingLastUpdate">
                        {{ U.formatDate(corporation.trackingLastUpdate) }}
                    </span>
                </p>
            </div>
            <div class="col-lg-6 text-end">
                <div class="dropdown">
                    <span class="small">Search in: &nbsp;</span>
                    <button title="Columns" class="btn btn-secondary btn-sm dropdown-toggle"
                            type="button" data-bs-toggle="dropdown" data-bs-auto-close="outside"
                            aria-label="Columns" aria-expanded="false">
                        <span role="img" class="fa fa-th-list"></span>
                        <span class="caret"></span>
                    </button>
                    <div class="dropdown-menu">
                        <label class="dropdown-item small" v-for="(column, idx) in columns" :key="idx">
                            <input class="form-check-input" type="checkbox" v-model="column.searchable"
                                   @change="table.draw()">
                            &nbsp; {{ column.name }}
                        </label>
                    </div>
                </div>
            </div>
        </div>
        <div class="row">
            <div class="col-lg-12">
                <table class="table table-hover nc-table-sm member-table" aria-label="Corporation members">
                    <thead>
                        <tr>
                            <th scope="col">Character</th>
                            <th scope="col">Account</th>
                            <th scope="col" title="ESI token status">ESI</th>
                            <th scope="col">Logon</th>
                            <th scope="col">Logoff</th>
                            <th scope="col">Location</th>
                            <th scope="col">Ship</th>
                            <th scope="col">Joined</th>
                        </tr>
                    </thead>
                </table>
                <p class="small text-muted">All dates and times are in GMT.</p>
            </div>
        </div>

    </div>
</template>

<script>
import {debounce} from "../../classes/Debounce";
import DataTable from 'datatables.net';
import 'datatables.net-bs5';
import 'datatables.net-bs5/css/dataTables.bootstrap5.css';
import {Tooltip} from 'bootstrap';
import {apis, callApi} from "../../classes/NeucoreApi";
import Helper from "../../classes/Helper";
import Util from "../../classes/Util";

export default {
    props: {
        route: Array,
    },

    data() {
        return {
            U: Util,
            h: new Helper(this),
            corporation: "", // empty string to select the first entry in the drop-down
            corporations: [],
            formOptions: {
                daysActive: null,
                daysInactive: null,
                account: null,
                tokenStatus: null,
                tokenChanged: null,
                mailCount: null,
            },
            table: null,
            columns: [
                { name: 'Character', searchable: true },
                { name: 'Account', searchable: true },
                { name: 'ESI', searchable: true },
                { name: 'Logon', searchable: true },
                { name: 'Logoff', searchable: true },
                { name: 'Location', searchable: true },
                { name: 'Ship', searchable: true },
                { name: 'Joined', searchable: true },
            ],
        }
    },

    mounted() {
        window.scrollTo(0,0);

        configureDataTable(this);
        getCorporations(this);
    },

    unmounted() {
        removeSearchFilter(this);
        this.memberTable.removeEventListener('click', this.showCharactersClick);
        this.table.clear();
        this.table.destroy();
    },

    watch: {
        route() {
            setOptionsFromPath(this);
            getMembersDelayed(this);
        },

        corporation() {
            setPathFromOptions(this);
        },

        formOptions: {
            handler() {
                setPathFromOptions(this);
            },
            deep: true
        }
    }
};

function getCorporations(vm) {
    callApi(apis.corporation.corporationTrackedCorporations.bind(apis.corporation))
        .then(data => {
            vm.corporations = data;
            setOptionsFromPath(vm); // call after list of corporation was populated
            getMembers(vm);
        })
        .catch(() => { // 403 usually
        });
}

const getMembersDelayed = debounce(vm => {
    getMembers(vm);
}, 400);

function getMembers(vm) {
    vm.table.clear();
    vm.table.draw();
    if (!vm.corporation) {
        return;
    }

    const opts = {
        inactive: vm.formOptions.daysInactive,
        active: vm.formOptions.daysActive,
        account: vm.formOptions.account,
        tokenStatus: vm.formOptions.tokenStatus,
        tokenStatusChanged: vm.formOptions.tokenChanged,
        mailCount: vm.formOptions.mailCount,
    };
    callApi(apis.corporation.members.bind(apis.corporation), {id: vm.corporation.id, ...opts})
        .then(data => {
            vm.table.clear(); // it can happen that two of these requests run in parallel
            vm.table.rows.add(data);
            vm.table.draw();
        }, error => {
            if (error.status === 403) {
                vm.h.message(error.message, 'warning', 2000);
            }
        });
}

function setOptionsFromPath(vm) {
    if (vm.route[1]) {
        const corporationId = Number.parseInt(vm.route[1], 10);
        for (const corporation of vm.corporations) {
            if (corporation.id === corporationId) {
                vm.corporation = corporation;
                break;
            }
        }
    }
    if (vm.route[2]) {
        vm.formOptions.daysInactive = vm.route[2];
    }
    if (vm.route[3]) {
        vm.formOptions.daysActive = vm.route[3];
    }
    if (vm.route[4]) {
        vm.formOptions.account = vm.route[4];
    }
    if (vm.route[5]) {
        vm.formOptions.tokenStatus = vm.route[5];
    }
    if (vm.route[6]) {
        vm.formOptions.tokenChanged = vm.route[6];
    }
    if (vm.route[7]) {
        vm.formOptions.mailCount = vm.route[7];
    }
}

function setPathFromOptions(vm) {
    const params = [
        vm.corporation !== '' ? vm.corporation.id : '',
        vm.formOptions.daysInactive,
        vm.formOptions.daysActive,
        vm.formOptions.account,
        vm.formOptions.tokenStatus,
        vm.formOptions.tokenChanged,
        vm.formOptions.mailCount,
    ];
    window.location.hash = `#Tracking/${params.join('/')}`;
}

function configureDataTable(vm) {
    const esiColumnText = (row) => {
        if (!row.character) {
            return '';
        }
        if (row.character.validToken) {
            return 'valid';
        }
        if (row.character.validToken === false) {
            return 'invalid';
        }
        return 'n/a';
    };

    vm.memberTable = document.querySelector('.member-table');

    // Delegate the clicks on the links in the Account column to the table element: the rows are
    // re-rendered on every draw, so a single persistent listener is sufficient instead of
    // rebinding on every draw.
    vm.showCharactersClick = (evt) => {
        const link = evt.target.closest('a[data-player-id]');
        if (link) {
            evt.preventDefault();
            vm.h.showCharacters(link.dataset.playerId);
        }
    };
    vm.memberTable.addEventListener('click', vm.showCharactersClick);

    vm.table = new DataTable(vm.memberTable, {
        lengthMenu: [
            [10, 25, 50, 100, 200, 500, 1000, 5000, -1],
            [10, 25, 50, 100, 200, 500, 1000, 5000, "All"]
        ],
        pageLength: 10,
        deferRender: true,
        order: [[3, "desc"]],
        'drawCallback': () => {
            document.querySelectorAll('.page-tracking [data-bs-toggle="tooltip"]').forEach(tooltip => {
                if (tooltip.dataset.tooltipInit !== '1') {
                    tooltip.dataset.tooltipInit = '1';
                    return new Tooltip(tooltip);
                }
            });
        },
        columns: [{
            // Character
            render: {
                _(data, type, row) {
                    return `
                        <a class="external" href="https://evewho.com/character/${row.id}" target="_blank"
                           rel="noopener noreferrer" title="Eve Who">${(row.name ? row.name : row.id)}</a>`;
                },
                sort(data, type, row) {
                    return row.name;
                },
            }
        }, {
            // Account
            render: {
                _(data, type, row) {
                    if (row.player) {
                        return `
                            <a href="#" data-player-id="${row.player.id}">
                                ${row.player.name} #${row.player.id}
                            </a>`;
                    } else if (row.missingCharacterMailSentNumber > 0) {
                        return `
                            <div class="text-with-tooltip" data-bs-toggle="tooltip" data-bs-html="true" tabindex="0" title="
                                Number mails sent: ${row.missingCharacterMailSentNumber}<br>
                                Last mail: ${Util.formatDate(row.missingCharacterMailSentDate)}<br>
                                Result: ${row.missingCharacterMailSentResult ? row.missingCharacterMailSentResult : ''}
                            ">n/a</div>`;
                    } else {
                        return '';
                    }
                },
                sort(data, type, row) {
                    return row.player ? row.player.name :
                        (row.missingCharacterMailSentNumber > 0 ? 'n/a' : '');
                },
            }
        }, {
            // ESI
            render: {
                _(data, type, row) {
                    const text = esiColumnText(row);
                    if (row.character && row.character.validTokenTime) {
                        return `
                            <div class="text-with-tooltip" data-bs-toggle="tooltip" data-bs-html="true" tabindex="0"
                                  title="Token status change date: ${Util.formatDate(row.character.validTokenTime)}<br>
                                        Token's last check date: ${Util.formatDate(row.character.tokenLastChecked)}">
                                ${text}
                            </div>`;
                    } else {
                        return text;
                    }
                },
                sort(data, type, row) {
                    return esiColumnText(row);
                }
            }
        }, {
            // Logon
            data(row) {
                return row.logonDate ? Util.formatDate(row.logonDate) : '';
            }
        }, {
            // Logoff
            data(row) {
                return row.logoffDate ? Util.formatDate(row.logoffDate) : '';
            }
        }, {
            // Location
            data(row) {
                if (row.location) {
                    return row.location.name ? row.location.name : row.location.id;
                }
                return '';
            }
        }, {
            // Ship
            data(row) {
                if (row.shipType) {
                    return row.shipType.name ? row.shipType.name : row.shipType.id;
                }
                return '';
            }
        }, {
            // Joined
            data(row) {
                return row.startDate ? Util.formatDate(row.startDate) : '';
            }
        }]
    });

    // Register the search filter only after the table was created: The DataTables constructor already
    // triggers an initial draw, and the filter must not run before vm.table was assigned.
    registerSearchFilter(vm);

    addSearchClearButton(vm);
}

/**
 * Add a clear button ("x") to the search field that DataTables generated: The native clear button
 * of search inputs is only rendered by WebKit/Blink browsers (e.g. Chrome), Firefox shows none.
 *
 * The button is only visible while the search field contains text. On click, the field is emptied
 * and the table search is reset via the API, because DataTables keeps its own search state - and
 * the custom search filter (see registerSearchFilter()) reads it via search().
 *
 * Does nothing if the search field cannot be found, e.g. in unit tests where DataTables is mocked.
 *
 * @param vm The component instance
 */
function addSearchClearButton(vm) {
    const container = vm.memberTable.closest('.dt-container');
    const input = container ? container.querySelector('.dt-search input[type="search"]') : null;
    if (!input) {
        return;
    }

    const wrapper = document.createElement('span');
    wrapper.className = 'search-wrap';

    const button = document.createElement('button');
    button.type = 'button';
    button.className = 'search-clear';
    button.title = 'Clear search';
    button.setAttribute('aria-label', 'Clear search');
    button.innerHTML = '<span class="fa fa-xmark" aria-hidden="true"></span>';

    input.before(wrapper);
    wrapper.append(input, button);

    const updateVisibility = () => {
        wrapper.classList.toggle('has-value', input.value !== '');
    };
    input.addEventListener('input', updateVisibility);
    updateVisibility();

    button.addEventListener('click', () => {
        input.value = '';
        updateVisibility();
        vm.table.search('').draw();
        input.focus();
    });
}

/**
 * Register the custom search filter for the member table: It limits the global search field to the
 * columns that are marked as searchable in the "Search in" drop-down.
 *
 * DataTables only supports a global list of custom search filters (not per table instance), so the
 * filter must be removed again when the component is unmounted (see unmounted()). Otherwise, the
 * old filter - which also references the destroyed component - would remain active for the new
 * table instance.
 *
 * @param vm The component instance
 */
function registerSearchFilter(vm) {
    vm.searchFilter = (settings, searchData) => {
        // The search term is read via the public search() API. It returns an empty string in its
        // initial state; the fallback below guards against undefined.
        const term = (vm.table.search() || '').toLowerCase().trim();
        for (let index = 0; index < vm.columns.length; index++) {
            if (!vm.columns[index].searchable) {
                continue;
            }
            if (searchData[index].toLowerCase().indexOf(term) !== -1) {
                return true;
            }
        }
        return false;
    };
    DataTable.ext.search.push(vm.searchFilter);
}

/**
 * Remove the custom search filter that was registered by registerSearchFilter().
 *
 * @param vm The component instance
 */
function removeSearchFilter(vm) {
    const index = DataTable.ext.search.indexOf(vm.searchFilter);
    if (index !== -1) {
        DataTable.ext.search.splice(index, 1);
    }
}
</script>

<style lang="scss" scoped>
    // DataTables re-renders table cells at runtime, hence :deep().
    :deep(.member-table) {
        // Left-align all cells (headers and content) for consistent layout.
        th,
        td {
            text-align: left !important;
        }

        // DataTables auto-detects date/numeric columns and applies
        // flex-direction: row-reverse to the header, placing sort arrows
        // on the left. Override to keep arrows on the right.
        th.dt-type-date .dt-column-header,
        th.dt-type-numeric .dt-column-header {
            flex-direction: row !important;
        }

        th:nth-child(2) {
          width: 15%; // +2.5
        }
        th:nth-child(3) {
          width: 5%; // -7.5
        }
        th:nth-child(6) {
          width: 20%; // +7.5
        }
        th:nth-child(7) {
          width: 10%; // -2.5
        }
    }
    .input-option {
        display: inline;
        width: 80px;
    }

    // Clear button ("x") for the search field of the member table, see addSearchClearButton().
    // The button is added to DOM that DataTables generated at runtime, hence :deep().
    :deep(.search-wrap) {
        display: inline-block;
        position: relative;

        input[type="search"] {
            padding-right: 1.7em; // room for the clear button

            // Hide the native clear button of search inputs: it is only rendered by WebKit/Blink
            // and would show up next to the custom button in Chrome.
            &::-webkit-search-cancel-button {
                -webkit-appearance: none;
            }
        }

        .search-clear {
            display: none;
            position: absolute;
            top: 50%;
            right: 0.45em;
            transform: translateY(-50%);
            padding: 0;
            border: none;
            background: none;
            line-height: 1;
            color: var(--bs-secondary-color);

            &:hover {
                color: var(--bs-body-color);
            }
        }

        &.has-value .search-clear {
            display: block;
        }
    }

    @supports (position: sticky) {
        :deep(.member-table) thead tr {
            position: sticky;
            top: 51px;
        }
    }
</style>
