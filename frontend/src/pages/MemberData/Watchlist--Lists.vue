<template>
<div>
    <div v-cloak v-if="tab === 'warnings' || tab === 'kick' || tab === 'allow'" class="card">
        <div class="card-body">
            <span v-if="tab === 'warnings'">
                List of player accounts that have characters in one of the configured alliances or corporations
                and additionally other characters in another player (non-NPC) corporations (that are not on the
                allowlist) and have not been manually excluded.<br>
                <span class="text-muted small">
                    <strong>Alliances</strong>: {{ nameList(alliances) }}<br>
                    <strong>Corporations</strong>: {{ nameList(corporations) }}
                </span>
            </span>
            <span v-if="tab === 'kick'">
                Player accounts from the warning list are moved here if they have characters in one of the
                alliances or corporations from the kicklist.<br>
                <span class="text-muted small">
                    <strong>Alliances</strong>: {{ nameList(kicklistAlliances) }}<br>
                    <strong>Corporations</strong>: {{ nameList(kicklistCorporations) }}
                </span>
            </span>
            <span v-if="tab === 'allow'">
                Player accounts that were manually excluded from the warning list or kicklist.<br>
                Alliances and corporations that were put on the allowlist.
            </span>
        </div>
    </div>

    <div class="row" v-cloak v-if="tab === 'warnings' || tab === 'kick' || tab === 'allow'">
        <div :class="{'col-lg-6': tab === 'allow', 'col-12': tab !== 'allow' }">
            <h2 class="mt-4">Players</h2>
            <table class="table table-hover nc-table-sm" aria-label="List of player accounts">
                <thead>
                    <tr>
                        <th scope="col">ID</th>
                        <th scope="col">Name</th>
                        <th scope="col" v-if="manageIds.indexOf(id) !== -1">Action</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="player in listContent.Player" :key="player.id">
                        <td>{{ player.id }}</td>
                        <td>
                            <a href="#" v-on:click.prevent="h.showCharacters(player.id)">
                                {{ player.name }}
                            </a>
                        </td>
                        <td v-if="manageIds.indexOf(id) !== -1">
                            <button v-if="tab === 'warnings' || tab === 'kick'" class="btn btn-primary btn-sm"
                                    v-on:click="addToAllowlist(player.id)">
                                Add to allowlist
                            </button>
                            <button v-if="tab === 'allow'" class="btn btn-primary btn-sm"
                                    v-on:click="removeFromAllowlist('Players', player.id)">Remove</button>
                        </td>
                    </tr>
                </tbody>
            </table>
            <p class="small text-muted">{{ listContent.Player.length }} player account(s)</p>
        </div>
        <div v-cloak v-if="tab === 'allow'" class="col-lg-6">
            <h2 class="mt-4">Alliances &amp; Corporations</h2>
            <div v-for="(listName, index) in ['Alliance', 'Corporation', 'Corporation']" :key="index">
                <h3 :id="getListHeadingId(listName, index)" class="mt-4">
                    {{listName}}s
                    <span v-if="index === 1">(manually added)</span>
                    <span v-if="index === 2">(automatically added*)</span>
                </h3>
                <table class="table table-hover nc-table-sm" :aria-labelledby="getListHeadingId(listName, index)">
                    <thead>
                        <tr>
                            <th scope="col">Ticker</th>
                            <th scope="col">Name</th>
                            <th scope="col" v-if="listName === 'Corporation'">Alliance</th>
                            <th scope="col" v-if="listName === 'Corporation'">auto</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="entity in getListContentFor(listName, index)" :key="entity.id">
                            <td>{{ entity.ticker }}</td>
                            <td>
                                <a v-if="listName === 'Alliance'" class="external"
                                   :href="`https://evewho.com/alliance/${entity.id}`"
                                   :aria-label="`${entity.name} – Alliance auf EveWho`"
                                   target="_blank" rel="noopener noreferrer">{{ entity.name }}</a>
                                <a v-if="listName === 'Corporation'" class="external"
                                   :href="`https://evewho.com/corporation/${entity.id}`"
                                   :aria-label="`${entity.name} – Corporation auf EveWho`"
                                   target="_blank" rel="noopener noreferrer">{{ entity.name }}</a>
                            </td>
                            <td v-if="listName === 'Corporation'">
                                <span v-if="entity.alliance">
                                    [{{ entity.alliance.ticker }}]
                                    {{ entity.alliance.name }}
                                </span>
                            </td>
                            <td v-if="listName === 'Corporation'">{{ entity.autoAllowlist }}</td>
                        </tr>
                    </tbody>
                </table>
                <p class="small text-muted">
                    <span v-if="index === 0">{{ listContent[listName].length }} alliances(s)</span>
                    <span v-if="index === 1">
                        {{ listContent[listName].filter(corporation => !corporation.autoAllowlist).length }}
                        corporation(s)
                    </span>
                    <span v-if="index === 2">
                        {{ listContent[listName].filter(corporation => corporation.autoAllowlist).length }}
                        corporation(s)
                        <br>
                        * Corporations are automatically added if all their members belong to the same account.
                    </span>
                </p>
            </div>
        </div>
    </div>
</div>
</template>

<script>
import {apis, callApi} from "../../classes/NeucoreApi";
import Helper from "../../classes/Helper";
import WatchlistSettings from './Watchlist--Settings.vue';

export default {
    components: {
        WatchlistSettings,
    },

    props: {
        id: Number,
        tab: String,
        manageIds: Array,
    },

    data() {
        return {
            h: new Helper(this),
            listContent: {
                Player: [],
                Alliance: [],
                Corporation: [],
            },
            alliances: [],
            corporations: [],
            kicklistAlliances: [],
            kicklistCorporations: [],
        }
    },

    mounted() {
        loadList(this);
    },

    watch: {
        id() {
            loadList(this);
        },
        tab() {
            loadList(this);
        },
    },

    methods: {
        getListContentFor(listName, index) {
            return this.listContent[listName].filter(entity =>
                listName !== 'Corporation' ||
                (index === 1 && !entity.autoAllowlist) ||
                (index === 2 && entity.autoAllowlist)
            );
        },

        getListHeadingId(listName, index) {
            return `watchlist-${this.id}-${listName}-${index}-heading`;
        },

        addToAllowlist(playerId) {
            if (!this.id) {
                return;
            }
            const reload = () => {
                loadList(this);
            };
            return callApi(apis.watchlist.watchlistExemptionAdd.bind(apis.watchlist),
                {id: this.id, player: playerId})
                .then(reload, reload);
        },

        /**
         * @param {string} type Players, Alliances or Corporations
         * @param {number} id
         */
        async removeFromAllowlist(type, id) {
            if (!this.id) {
                return;
            }
            let fn;
            let params;
            if (type === 'Players') {
                fn = apis.watchlist.watchlistExemptionRemove.bind(apis.watchlist);
                params = {id: this.id, player: id};
            } else if (type === 'Alliances') {
                fn = apis.watchlist.watchlistAllowlistAllianceRemove.bind(apis.watchlist);
                params = {id: this.id, alliance: id};
            } else if (type === 'Corporations') {
                fn = apis.watchlist.watchlistAllowlistCorporationRemove.bind(apis.watchlist);
                params = {id: this.id, corporation: id};
            } else {
                return;
            }

            try {
                await callApi(fn, params);
            } catch { // reload anyway
            }
            loadList(this, true);
        },

        /**
         * @param {array} entities
         * @returns {string}
         */
        nameList(entities) {
            return entities.map(entity => {
                return entity.name;
            }).join(', ');
        },
    },
}

/**
 * @param vm
 * @param {boolean} [onlyPlayers] for allowlist, reload players only
 */
function loadList(vm, onlyPlayers) {
    if (!vm.id) {
        return;
    }

    // load table data
    if (vm.tab === 'warnings') {
        callApi(apis.watchlist.watchlistPlayers.bind(apis.watchlist), {id: vm.id})
            .then(data => {
                vm.listContent.Player = data;
            }, () => {
                vm.listContent.Player = [];
                vm.h.message('Failed to load list.', 'error');
            });
    } else if (vm.tab === 'allow') {
        callApi(apis.watchlist.watchlistExemptionList.bind(apis.watchlist), {id: vm.id})
            .then(data => {
                vm.listContent.Player = data;
            }, () => {
                vm.listContent.Player = [];
                vm.h.message('Failed to load list.', 'error');
            });
        if (onlyPlayers) {
            return;
        }

        vm.listContent.Alliance = [];
        callApi(apis.watchlist.watchlistAllowlistAllianceList.bind(apis.watchlist), {id: vm.id})
            .then(data => {
                vm.listContent.Alliance = data;
            }, () => {
                vm.h.message('Failed to load list.', 'error');
            });

        vm.listContent.Corporation = [];
        callApi(apis.watchlist.watchlistAllowlistCorporationList.bind(apis.watchlist), {id: vm.id})
            .then(data => {
                vm.listContent.Corporation = data;
            }, () => {
                vm.h.message('Failed to load list.', 'error');
            });
    } else if (vm.tab === 'kick') {
        callApi(apis.watchlist.watchlistPlayersKicklist.bind(apis.watchlist), {id: vm.id})
            .then(data => {
                vm.listContent.Player = data;
            }, () => {
                vm.listContent.Player = [];
                vm.h.message('Failed to load list.', 'error');
            });
    }

    // load alliance and corporation config
    if (vm.tab === 'warnings') {
        vm.alliances = [];
        callApi(apis.watchlist.watchlistAllianceList.bind(apis.watchlist), {id: vm.id})
            .then(data => {
                vm.alliances = data;
            }, () => {
                vm.h.message('Failed to load list.', 'error');
            });

        vm.corporations = [];
        callApi(apis.watchlist.watchlistCorporationList.bind(apis.watchlist), {id: vm.id})
            .then(data => {
                vm.corporations = data;
            }, () => {
                vm.h.message('Failed to load list.', 'error');
            });
    }

    // load kicklist alliance and corporation config
    if (vm.tab === 'kick') {
        vm.kicklistAlliances = [];
        callApi(apis.watchlist.watchlistKicklistAllianceList.bind(apis.watchlist), {id: vm.id})
            .then(data => {
                vm.kicklistAlliances = data;
            }, () => {
                vm.h.message('Failed to load list.', 'error');
            });

        vm.kicklistCorporations = [];
        callApi(apis.watchlist.watchlistKicklistCorporationList.bind(apis.watchlist), {id: vm.id})
            .then(data => {
                vm.kicklistCorporations = data;
            }, () => {
                vm.h.message('Failed to load list.', 'error');
            });
    }
}
</script>

<style scoped>
    table thead th {
        position: sticky;
        top: 51px;
    }
</style>
