<!--
Select and table to add and remove objects from other objects.
-->

<template>
    <div class="card border-secondary mb-3" :class="cardClass">

        <div v-cloak v-if="showGroupsEntity" class="modal fade" id="showGroupsModal">
            <div class="modal-dialog">
                <div class="modal-content">
                    <div class="modal-header">
                        <h5 class="modal-title">
                            [{{ showGroupsEntity.ticker }}]
                            {{ showGroupsEntity.name }}
                        </h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body">
                        <p>Other groups that use this alliance/corporation:</p>
                        <ul class="list-group">
                            <li v-for="group in showGroupsEntity.groups" class="list-group-item">
                                {{ group.name }}
                            </li>
                        </ul>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                    </div>
                </div>
            </div>
        </div>

        <div v-cloak class="card-body" :class="cardBodyClass">
            <p v-cloak v-if="type === 'Group' && contentType === 'managers'">
                Managers can add and remove players to a group.
            </p>
            <p v-cloak v-if="type === 'Group' && contentType === 'requiredGroups'">
                <strong>Required Groups</strong><br>
                Add groups that are a prerequisite (<em>any one</em> of them) to be a member of that group.
            </p>
            <p v-cloak v-if="type === 'Group' && contentType === 'forbiddenGroups'">
                <strong>Forbidden Groups</strong><br>
                Add groups that an account cannot be a member of (<em>any one</em> of them) to be a
                member of that group.
            </p>
            <p v-cloak v-if="type === 'App' && contentType === 'managers'">
                Managers can change the application secret.
            </p>
            <p v-cloak v-if="
                (type === 'Group') &&
                (contentType === 'alliances' || contentType === 'corporations')
            ">
                Players in these {{contentType}} are automatically added to the group and removed when they leave.
            </p>
            <p v-cloak v-if="type === 'App' && contentType === 'corporations'">
                If an app has corporations, it may only access data of players that have at least
                one character in one of those corporations.
                If access groups are assigned as well, a player is visible if it either condition.
            </p>
            <p v-cloak v-if="type === 'App' && contentType === 'accessGroups'">
                If an app has access groups, it may only access data of players that are a member
                of at least one of those groups or that have applied to one of those groups
                (regardless of the application status).
                If corporations are assigned as well, a player is visible if it meets either condition.
            </p>
            <p v-cloak v-if="type === 'Role' && contentType === 'requiredGroups'">
                <strong>Required Groups</strong><br>
                Add groups that are required (<em>any one</em> of them) to keep the role.
            </p>
            <div class="row mb-1" v-cloak v-if="type === 'App' && contentType === 'groups'">
                <p class="col-9">
                    The application can only see groups that are listed here.
                </p>
                <div class="col-3 text-end">
                    <button class="btn btn-sm btn-outline-warning" v-on:click="addAllGroupsToApp()">
                        Add all groups to app
                    </button>
                </div>
            </div>
            <p v-cloak v-if="type === 'App' && contentType === 'roles'">
                See
                <a class="external" :href="`${settings.repository}/blob/main/doc/API.md`"
                   target="_blank" rel="noopener noreferrer">doc/API.md</a>
                for permissions for each role.
            </p>
            <p v-cloak v-if="type === 'App' && contentType === 'eveLogins'">
                The app can only use ESI tokens from selected EVE logins.
            </p>
            <p v-cloak v-if="type === 'Corporation' && contentType === 'groups'">
                Members of these groups can view the tracking data of the selected corporation.<br>
                Director(s) with valid ESI token:
                <span v-for="director in directors">
                    <a href="#" v-on:click.prevent="h.showCharacters(director.playerId)">
                        {{ director.name }}</a>&nbsp;
                </span>
            </p>
            <p v-cloak v-if="type === 'Watchlist' && contentType === 'groups'">
                Groups whose members are allowed to view the lists.
            </p>
            <p v-cloak v-if="type === 'Watchlist' && contentType === 'groupsManage'">
                Groups whose members are allowed to add and remove accounts and corporations from
                the kick and allow lists and edit the list configuration (unless locked in settings).
            </p>

            <multiselect v-if="!useCharacterSearch"
                         v-model="newObject" :options="currentSelectContent"
                         v-bind:placeholder="placeholder"
                         label="name" track-by="id"
                         :loading="isLoading"
                         :searchable="true"
                         @search-change="findSelectContent"
                         :custom-label="customLabel">
            </multiselect>

            <character-search v-if="useCharacterSearch" :admin="searchAdmin" :currentOnly="searchCurrentOnly"
                              v-on:result="searchResult = $event"></character-search>
            <character-result v-if="useCharacterSearch" :admin="searchAdmin"
                              :searchResult="searchResult"
                              :selectedPlayers="tableContent"
                              v-on:add="addOrRemoveEntityToEntity($event, 'add')"
                              v-on:remove="addOrRemoveEntityToEntity($event, 'remove')"></character-result>

        </div>

        <div :class="{ 'table-responsive': !sticky}">
            <table v-cloak v-if="typeId || typeName" class="table table-hover mb-0 nc-table-sm"
                   aria-describedby="Elements already added">
                <thead :class="{ 'sticky': sticky > 0}">
                    <tr>
                        <th scope="col" :style="stickyTop" v-if="
                                contentType === 'managers' || contentType === 'groups' ||
                                contentType === 'requiredGroups' || contentType === 'forbiddenGroups' ||
                                contentType === 'groupsManage' || contentType === 'accessGroups' ||
                                contentType === 'corporations' || contentType === 'alliances'">
                            <span v-if="
                                contentType === 'managers' || contentType === 'groups' ||
                                contentType === 'requiredGroups' || contentType === 'forbiddenGroups' ||
                                contentType === 'groupsManage' || contentType === 'accessGroups'">
                                ID
                            </span>
                            <span v-else>EVE ID</span>
                        </th>
                        <th scope="col" :style="stickyTop" v-if="
                            contentType === 'corporations' || contentType === 'alliances'">Ticker</th>
                        <th scope="col" :style="stickyTop">Name</th>
                        <th scope="col" :style="stickyTop" v-if="contentType === 'managers'">Characters</th>
                        <th scope="col" :style="stickyTop" v-if="contentType === 'corporations'">Alliance</th>
                        <th scope="col" :style="stickyTop" class="text-nowrap" v-if="
                            contentType === 'corporations' && type === 'WatchlistAllowlist'">auto *</th>
                        <th scope="col" :style="stickyTop" v-if="
                            type === 'Group' &&
                            (contentType === 'corporations' || contentType === 'alliances')">Groups</th>
                        <th scope="col" :style="stickyTop">Action</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="row in tableContent">
                        <td v-if="
                                contentType === 'managers' || contentType === 'groups' ||
                                contentType === 'requiredGroups' || contentType === 'forbiddenGroups' ||
                                contentType === 'groupsManage' || contentType === 'accessGroups' ||
                                contentType === 'corporations' ||
                                contentType === 'alliances'">
                            {{ row.id }}
                        </td>
                        <td v-if="contentType === 'corporations' || contentType === 'alliances'">{{ row.ticker }}</td>
                        <td>
                            <a v-if="contentType === 'corporations'" class="external" rel="noopener noreferrer"
                               target="_blank" :href="`https://evewho.com/corporation/${row.id}`">{{ row.name }}</a>
                            <a v-else-if="contentType === 'alliances'" class="external" rel="noopener noreferrer"
                               target="_blank" :href="`https://evewho.com/alliance/${row.id}`">{{ row.name }}</a>
                            <a v-else-if="contentType === 'managers' && h.hasRole('user-admin')"
                               :href="`#UserAdmin/${row.id}`" title="User Administration">{{ row.name }}</a>
                            <a v-else-if="contentType === 'accessGroups' && h.hasRole('group-admin')"
                               :href="`#GroupAdmin/${row.id}`">{{ row.name }}</a>
                            <span v-else>{{ row.name }}</span>
                        </td>
                        <td v-if="contentType === 'managers'">
                            <button class="btn btn-info btn-sm" v-on:click="h.showCharacters(row.id)">
                                Show characters
                            </button>
                        </td>
                        <td v-if="contentType === 'corporations'">
                            <a v-if="row.alliance" class="external" target="_blank" rel="noopener noreferrer"
                               :href="`https://evewho.com/alliance/${row.alliance.id}`">
                                [{{ row.alliance.ticker }}] {{ row.alliance.name }}</a>
                        </td>
                        <td v-if="contentType === 'corporations' && type === 'WatchlistAllowlist'">
                            {{ row.autoAllowlist }}
                        </td>
                        <td v-if="
                                type === 'Group' &&
                                (contentType === 'corporations' || contentType === 'alliances')">
                            <button class="btn btn-info btn-sm" v-on:click="showGroups(row.id)">Show groups</button>
                        </td>
                        <td>
                            <button class="btn btn-danger btn-sm"
                                    v-on:click="addOrRemoveEntityToEntity(row.id, 'remove')">
                                Remove
                                <span v-if="contentType === 'corporations'">corporation</span>
                                <span v-if="contentType === 'alliances'">alliance</span>
                                <span v-if="contentType === 'managers'">manager</span>
                                <span v-if="contentType === 'groups' || contentType === 'requiredGroups' ||
                                            contentType === 'forbiddenGroups' ||
                                            contentType === 'accessGroups'">group</span>
                                <span v-if="contentType === 'roles'">role</span>
                                <span v-if="contentType === 'eveLogins'">EVE login</span>
                            </button>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
        <p v-if="contentType === 'corporations' && type === 'WatchlistAllowlist'" class="small text-muted ms-1 mt-1">
            * Corporations are automatically added (and removed accordingly) if all their members belong to
            the same account.
        </p>
    </div> <!-- card -->
</template>

<script>
import {toRef} from "vue";
import {Modal} from "bootstrap";
import Multiselect from '@suadelabs/vue3-multiselect';
import {apis, callApi} from "../classes/NeucoreApi";
import Data from '../classes/Data';
import Helper from "../classes/Helper";
import Util from "../classes/Util";
import CharacterSearch from '../components/CharacterSearch.vue';
import CharacterResult from '../components/CharacterResult.vue';

export default {
    components: {
        CharacterSearch,
        CharacterResult,
        Multiselect,
    },

    inject: ['store'],

    props: {
        /**
         * Content of the select box, e.g. "managers"
         */
        contentType: '',

        /**
         * Type of entity to add/remove items from, e.g. "Group"
         */
        type: '',

        /**
         * ID of entity to add/remove items from, e.g. 12
         */
        typeId: Number,

        /**
         * Unique name of entity to add/remove items from, e.g. user-chars
         */
        typeName: String,

        /**
         * Optional offset top for a sticky table head.
         */
        sticky: Number,

        searchCurrentOnly: Boolean,

        cardClass: String,

        cardBodyClass: String,
    },

    data() {
        return {
            h: new Helper(this),
            settings: toRef(this.store.state, 'settings'),
            player: toRef(this.store.state, 'player'),
            newObject: "", // empty string to select the first entry in the drop-down
            placeholder: "", // placeholder for the multi-select
            selectContentLoaded: [], // all options from backend
            currentSelectContent: [], // copy of selectContentLoaded without items from the table
            tableContent: [],
            showGroupsEntity: null, // one alliance or corporation object with groups
            withGroups: [], // all alliances or corporations with groups
            isLoading: false,
            useCharacterSearch: false,
            searchAdmin: false,
            searchResult: [],
            directors: [],
        }
    },

    computed: {
        stickyTop() {
            return {
                top: `${this.sticky}px`,
            };
        }
    },

    mounted() {
        setUseCharacterSearch(this);
        this.customPlaceholder();
        this.getSelectContent();
        if (this.typeId || this.typeName) {
            this.getTableContent();
            this.getWithGroups();
            fetchDirector(this);
        }
    },

    watch: {
        typeId() {
            this.newObject = "";
            if (this.typeId) {
                this.getTableContent();
                fetchDirector(this);
            }
        },

        typeName() {
            this.newObject = "";
            if (this.typeName) {
                this.getTableContent();
                fetchDirector(this);
            }
        },

        contentType() {
            setUseCharacterSearch(this);
            this.newObject = "";
            this.customPlaceholder();
            this.getSelectContent();
            if (this.typeId || this.typeName) {
                this.getTableContent();
                this.getWithGroups();
            }
        },

        newObject() {
            if (this.newObject === "") {
                return;
            }
            this.addOrRemoveEntityToEntity(this.newObject.id, 'add');
            this.newObject = "";
        },

        selectContentLoaded() {
            this.removeSelectedOptions();
        },

        tableContent() {
            this.removeSelectedOptions();
        },
    },

    methods: {
        customPlaceholder() {
            if (this.contentType === 'managers') {
                this.placeholder = 'Add manager';
            } else if (this.contentType === 'alliances') {
                this.placeholder = `Add alliance ${Data.messages.typeToSearch2}`;
            } else if (this.contentType === 'corporations') {
                this.placeholder = `Add corporation ${Data.messages.typeToSearch2}`;
            } else if (
                this.contentType === 'groups' || this.contentType === 'groupsManage' ||
                this.contentType === 'requiredGroups' || this.contentType === 'forbiddenGroups'
            ) {
                this.placeholder = 'Add group';
            } else if (this.contentType === 'accessGroups') {
                this.placeholder = 'Add access group';
            } else if (this.contentType === 'roles') {
                this.placeholder = 'Add role';
            } else if (this.contentType === 'eveLogins') {
                this.placeholder = 'EVE login';
            }
        },

        customLabel(option) {
            let label = option.name;
            if (this.contentType === 'managers') {
                label += ` #${option.id}`
            } else if (this.contentType === 'corporations' || this.contentType === 'alliances') {
                label += ` [${option.ticker}]`;
            }
            if (this.contentType === 'corporations' && option.alliance) {
                label += ` - ${option.alliance.name} [${option.alliance.ticker}]`;
            }
            return label
        },

        findSelectContent(query) {
            if (['corporations', 'alliances'].indexOf(this.contentType) !== -1) {
                const type = this.contentType === 'corporations' ? 'Corporations' : 'Alliances';
                this.isLoading = true;
                Util.findCorporationsOrAlliancesDelayed(query, type, result => {
                    this.isLoading = false;
                    this.selectContentLoaded = result;
                });
            }
        },

        async getSelectContent() {
            this.selectContentLoaded = [];

            let fn;
            if (this.contentType === 'managers') {
                if (this.type === 'Group') {
                    fn = apis.player.groupManagers.bind(apis.player);
                } else if (this.type === 'App') {
                    fn = apis.player.appManagers.bind(apis.player);
                }
            } else if (['corporations', 'alliances'].indexOf(this.contentType) !== -1) {
                return; // These use Ajax search
            } else if (
                (
                    this.type === 'App' ||
                    this.type === 'Corporation' ||
                    this.type === 'Group' ||
                    this.type === 'Player' ||
                    this.type === 'Role' ||
                    this.type === 'Watchlist'
                )
                &&
                (
                    this.contentType === 'groups' ||
                    this.contentType === 'groupsManage' ||
                    this.contentType === 'requiredGroups' ||
                    this.contentType === 'forbiddenGroups' ||
                    this.contentType === 'accessGroups'
                )
            ) {
                fn = apis.group.userGroupAll.bind(apis.group);
            } else if (this.contentType === 'roles') {
                this.selectContentLoaded = [
                    { id: 'app-groups', name: 'app-groups' },
                    { id: 'app-chars', name: 'app-chars' },
                    { id: 'app-tracking', name: 'app-tracking' },
                    { id: 'app-esi-login', name: 'app-esi-login' },
                    { id: 'app-esi-proxy', name: 'app-esi-proxy' },
                    { id: 'app-esi-token', name: 'app-esi-token' },
                    { id: 'app-mcp', name: 'app-mcp' },
                ];
                return;
            } else if (this.contentType === 'eveLogins') {
                fn = apis.settings.userSettingsEveLoginList.bind(apis.settings);
            }
            if (!fn) {
                return;
            }

            try {
                this.selectContentLoaded = await callApi(fn);
            } catch { // 403 usually
            }
        },

        async getTableContent() {
            this.tableContent = [];

            let fn;
            if (this.type === 'Group' && this.contentType === 'managers') {
                fn = apis.group.userGroupManagers.bind(apis.group);
            } else if (this.type === 'App' && this.contentType === 'managers') {
                fn = apis.app.userAppManagers.bind(apis.app);
            } else if (this.type === 'Group' && this.contentType === 'corporations') {
                fn = apis.group.corporations.bind(apis.group);
            } else if (this.type === 'Group' && this.contentType === 'alliances') {
                fn = apis.group.alliances.bind(apis.group);
            } else if (
                this.type === 'App'
                && (
                    this.contentType === 'groups'
                    || this.contentType === 'roles'
                    || this.contentType === 'eveLogins'
                    || this.contentType === 'corporations'
                    || this.contentType === 'accessGroups'
                )
            ) {
                fn = apis.app.userAppShow.bind(apis.app);
            } else if (this.type === 'Player' && this.contentType === 'groups') {
                fn = apis.player.showById.bind(apis.player);
            } else if (this.type === 'Group' && this.contentType === 'requiredGroups') {
                fn = apis.group.requiredGroups.bind(apis.group);
            } else if (this.type === 'Group' && this.contentType === 'forbiddenGroups') {
                fn = apis.group.userGroupForbiddenGroups.bind(apis.group);
            } else if (this.type === 'Corporation' && this.contentType === 'groups') {
                fn = apis.corporation.getGroupsTracking.bind(apis.corporation);
            } else if (this.type === 'Watchlist' && this.contentType === 'groups') {
                fn = apis.watchlist.watchlistGroupList.bind(apis.watchlist);
            } else if (this.type === 'Watchlist' && this.contentType === 'groupsManage') {
                fn = apis.watchlist.watchlistManagerGroupList.bind(apis.watchlist);
            } else if (this.type === 'Watchlist' && this.contentType === 'alliances') {
                fn = apis.watchlist.watchlistAllianceList.bind(apis.watchlist);
            } else if (this.type === 'Watchlist' && this.contentType === 'corporations') {
                fn = apis.watchlist.watchlistCorporationList.bind(apis.watchlist);
            } else if (
                (this.type === 'WatchlistKicklist' || this.type === 'WatchlistAllowlist') &&
                this.contentType === 'alliances'
            ) {
                fn = this.type === 'WatchlistKicklist' ?
                    apis.watchlist.watchlistKicklistAllianceList.bind(apis.watchlist) :
                    apis.watchlist.watchlistAllowlistAllianceList.bind(apis.watchlist);
            } else if (
                (this.type === 'WatchlistKicklist' || this.type === 'WatchlistAllowlist') &&
                this.contentType === 'corporations'
            ) {
                fn = this.type === 'WatchlistKicklist' ?
                    apis.watchlist.watchlistKicklistCorporationList.bind(apis.watchlist) :
                    apis.watchlist.watchlistAllowlistCorporationList.bind(apis.watchlist);
            } else if (this.type === 'Role') {
                fn = apis.role.userRoleRequiredGroups.bind(apis.role);
            }
            if (!fn) {
                return;
            }

            const params = this.type === 'Role' ? {roleName: this.typeName} : {id: this.typeId};
            try {
                const data = await callApi(fn, params);
                if (this.type === 'App' && this.contentType === 'groups') {
                    this.tableContent = data.groups;
                } else if (this.type === 'App' && this.contentType === 'roles') {
                    // transform string to object and remove "app" role
                    const roles = [];
                    for (const role of data.roles) {
                        if (role !== 'app') {
                            roles.push({ id: role, name: role });
                        }
                    }
                    this.tableContent = roles;
                } else if (this.type === 'App' && this.contentType === 'eveLogins') {
                    this.tableContent = data.eveLogins;
                } else if (this.type === 'App' && this.contentType === 'corporations') {
                    this.tableContent = data.corporations || [];
                } else if (this.type === 'App' && this.contentType === 'accessGroups') {
                    this.tableContent = data.accessGroups || [];
                }  else if (this.type === 'Player') {
                    this.tableContent = data.groups;
                    this.$emit('activePlayer', data); // pass data to parent
                }  else {
                    this.tableContent = data;
                }
            } catch { // 403 usually
                if (this.type === 'Player') {
                    this.$emit('activePlayer', null); // pass data to parent
                }
            }
        },

        async getWithGroups() {
            if (this.type !== 'Group') {
                return;
            }

            this.withGroups = [];

            let fn;
            if (this.contentType === 'corporations') {
                fn = apis.corporation.userCorporationWithGroups.bind(apis.corporation);
            } else if (this.contentType === 'alliances') {
                fn = apis.alliance.withGroups.bind(apis.alliance);
            } else {
                return;
            }

            try {
                this.withGroups = await callApi(fn);
            } catch { // 403 usually
            }
        },

        removeSelectedOptions() {
            this.currentSelectContent = [...this.selectContentLoaded]; // copy by value
            let removed = 0;
            for (const [index, option] of this.selectContentLoaded.entries()) {
                for (const row of this.tableContent) {
                    if (row.id === option.id) {
                        this.currentSelectContent.splice(index - removed, 1);
                        removed ++;
                        break;
                    }
                }
            }
        },

        showGroups(corpOrAllianceId) {
            this.showGroupsEntity = null;
            for (const entity of this.withGroups) {
                if (entity.id === corpOrAllianceId) {
                    this.showGroupsEntity = entity;
                    break;
                }
            }
            window.setTimeout(() => {
                new Modal('#showGroupsModal').show();
            }, 10);
        },

        /**
         * @param {number|string} id ID of the entity or role name to be added or removed
         * @param {string} action "add" or "remove"
         */
        async addOrRemoveEntityToEntity(id, action) {
            let fn;
            let params;
            let on400;
            if (
                this.type === 'App' &&
                (this.contentType === 'groups' || this.contentType === 'roles' || this.contentType === 'eveLogins')
            ) {
                if (this.contentType === 'groups') {
                    if (action === 'add') {
                        fn = apis.app.userAppAddGroup.bind(apis.app);
                    } else {
                        fn = apis.app.userAppRemoveGroup.bind(apis.app);
                    }
                    params = {id: this.typeId, gid: id};
                } else if (this.contentType === 'roles') {
                    if (action === 'add') {
                        fn = apis.app.userAppAddRole.bind(apis.app);
                    } else {
                        fn = apis.app.userAppRemoveRole.bind(apis.app);
                    }
                    params = {id: this.typeId, name: id};
                } else if (this.contentType === 'eveLogins') {
                    if (action === 'add') {
                        fn = apis.app.userAppAddEveLogin.bind(apis.app);
                    } else {
                        fn = apis.app.userAppRemoveEveLogin.bind(apis.app);
                    }
                    params = {id: this.typeId, eveLoginId: id};
                }
            } else if (this.type === 'Player') {
                if (action === 'add') {
                    fn = apis.group.addMember.bind(apis.group);
                    on400 = Data.messages.errorRequiredForbiddenGroup;
                } else {
                    fn = apis.group.removeMember.bind(apis.group);
                }
                params = {id: id, pid: this.typeId};
            } else if (
                this.type === 'Group' &&
                (this.contentType === 'corporations' || this.contentType === 'alliances')
            ) {
                if (this.contentType === 'corporations') {
                    if (action === 'add') {
                        fn = apis.corporation.userCorporationAddGroup.bind(apis.corporation);
                    } else {
                        fn = apis.corporation.userCorporationRemoveGroup.bind(apis.corporation);
                    }
                } else if (this.contentType === 'alliances') {
                    if (action === 'add') {
                        fn = apis.alliance.addGroup.bind(apis.alliance);
                    } else {
                        fn = apis.alliance.removeGroup.bind(apis.alliance);
                    }
                }
                params = {id: id, gid: this.typeId};
            } else if (
                this.type === 'Group' &&
                (this.contentType === 'requiredGroups' || this.contentType === 'forbiddenGroups')
            ) {
                if (this.contentType === 'requiredGroups') {
                    if (action === 'add') {
                        fn = apis.group.addRequiredGroup.bind(apis.group);
                    } else {
                        fn = apis.group.removeRequiredGroup.bind(apis.group);
                    }
                } else {
                    if (action === 'add') {
                        fn = apis.group.userGroupAddForbiddenGroup.bind(apis.group);
                    } else {
                        fn = apis.group.userGroupRemoveForbiddenGroup.bind(apis.group);
                    }
                }
                params = {id: this.typeId, groupId: id};
            } else if (this.type === 'App' && this.contentType === 'corporations') {
                if (action === 'add') {
                    fn = apis.app.userAppAddCorporation.bind(apis.app);
                } else {
                    fn = apis.app.userAppRemoveCorporation.bind(apis.app);
                }
                params = {id: this.typeId, corporationId: id};
            } else if (this.type === 'App' && this.contentType === 'accessGroups') {
                if (action === 'add') {
                    fn = apis.app.userAppAddAccessGroup.bind(apis.app);
                } else {
                    fn = apis.app.userAppRemoveAccessGroup.bind(apis.app);
                }
                params = {id: this.typeId, groupId: id};
            } else if (this.contentType === 'managers') {
                if (this.type === 'Group') {
                    if (action === 'add') {
                        fn = apis.group.userGroupAddManager.bind(apis.group);
                        on400 = Data.messages.errorRoleRequiredGroup;
                    } else {
                        fn = apis.group.userGroupRemoveManager.bind(apis.group);
                    }
                } else if (this.type === 'App') {
                    if (action === 'add') {
                        fn = apis.app.userAppAddManager.bind(apis.app);
                        on400 = Data.messages.errorRoleRequiredGroup;
                    } else {
                        fn = apis.app.userAppRemoveManager.bind(apis.app);
                    }
                }
                params = {id: this.typeId, pid: id};
            } else if (this.type === 'Corporation') {
                if (action === 'add') {
                    fn = apis.corporation.addGroupTracking.bind(apis.corporation);
                } else {
                    fn = apis.corporation.removeGroupTracking.bind(apis.corporation);
                }
                params = {id: this.typeId, groupId: id};
            } else if (
                this.type === 'Watchlist' ||
                this.type === 'WatchlistKicklist' ||
                this.type === 'WatchlistAllowlist'
            ) {
                if (this.type === 'Watchlist') {
                    if (this.contentType === 'groups') {
                        if (action === 'add') {
                            fn = apis.watchlist.watchlistGroupAdd.bind(apis.watchlist);
                        } else {
                            fn = apis.watchlist.watchlistGroupRemove.bind(apis.watchlist);
                        }
                        params = {id: this.typeId, group: id};
                    } else if (this.contentType === 'groupsManage') {
                        if (action === 'add') {
                            fn = apis.watchlist.watchlistManagerGroupAdd.bind(apis.watchlist);
                        } else {
                            fn = apis.watchlist.watchlistManagerGroupRemove.bind(apis.watchlist);
                        }
                        params = {id: this.typeId, group: id};
                    } else if (this.contentType === 'alliances') {
                        if (action === 'add') {
                            fn = apis.watchlist.watchlistAllianceAdd.bind(apis.watchlist);
                        } else {
                            fn = apis.watchlist.watchlistAllianceRemove.bind(apis.watchlist);
                        }
                        params = {id: this.typeId, alliance: id};
                    } else {
                        if (action === 'add') {
                            fn = apis.watchlist.watchlistCorporationAdd.bind(apis.watchlist);
                        } else {
                            fn = apis.watchlist.watchlistCorporationRemove.bind(apis.watchlist);
                        }
                        params = {id: this.typeId, corporation: id};
                    }
                } else if (this.type === 'WatchlistKicklist') {
                    if (this.contentType === 'alliances') {
                        if (action === 'add') {
                            fn = apis.watchlist.watchlistKicklistAllianceAdd.bind(apis.watchlist);
                        } else {
                            fn = apis.watchlist.watchlistKicklistAllianceRemove.bind(apis.watchlist);
                        }
                        params = {id: this.typeId, alliance: id};
                    } else {
                        if (action === 'add') {
                            fn = apis.watchlist.watchlistKicklistCorporationAdd.bind(apis.watchlist);
                        } else {
                            fn = apis.watchlist.watchlistKicklistCorporationRemove.bind(apis.watchlist);
                        }
                        params = {id: this.typeId, corporation: id};
                    }
                } else if (this.type === 'WatchlistAllowlist') {
                    if (this.contentType === 'alliances') {
                        if (action === 'add') {
                            fn = apis.watchlist.watchlistAllowlistAllianceAdd.bind(apis.watchlist);
                        } else {
                            fn = apis.watchlist.watchlistAllowlistAllianceRemove.bind(apis.watchlist);
                        }
                        params = {id: this.typeId, alliance: id};
                    } else {
                        if (action === 'add') {
                            fn = apis.watchlist.watchlistAllowlistCorporationAdd.bind(apis.watchlist);
                        } else {
                            fn = apis.watchlist.watchlistAllowlistCorporationRemove.bind(apis.watchlist);
                        }
                        params = {id: this.typeId, corporation: id};
                    }
                }
            } else if (this.type === 'Role') {
                if (action === 'add') {
                    fn = apis.role.userRoleAddRequiredGroup.bind(apis.role);
                } else {
                    fn = apis.role.userRoleRemoveRequiredGroup.bind(apis.role);
                }
                params = {roleName: this.typeName, groupId: id};
            }
            if (!fn) {
                return;
            }

            try {
                await callApi(fn, params);
            } catch (error) { // 403 usually
                if (error.status === 400 && on400) {
                    this.h.message(on400, 'warning');
                }
                return;
            }

            if (
                (this.type === 'Player' && this.typeId === this.player.id) ||
                (
                    this.type === 'Watchlist' &&
                    (this.contentType === 'groups' || this.contentType === 'groupsManage')
                ) ||
                (
                    (this.type === 'Group' || this.type === 'App') &&
                    this.contentType === 'managers' &&
                    id === this.player.id
                ) ||
                (this.type === 'Corporation' && this.contentType === 'groups') // Tracking Admin
            ) {
                this.emitter.emit('playerChange');
            }
            if (
                this.type === 'Group' &&
                (this.contentType === 'corporations' || this.contentType === 'alliances')
            ) {
                void this.getWithGroups();
            }

            void this.getTableContent();
        },

        async addAllGroupsToApp() {
            if (!this.typeId || this.type !== 'App') {
                return;
            }
            for (const group of [...this.currentSelectContent]) {
                try {
                    await callApi(apis.app.userAppAddGroup.bind(apis.app), {id: this.typeId, gid: group.id});
                } catch (error) {
                    if (error.status === 429) {
                        this.h.message('Too many requests. Reload the tab and try again.', 'warning');
                    } else { // 403 usually
                        this.h.message('Failed with status: ' + error.status, 'warning');
                    }
                    break;
                }
            }
            void this.getTableContent();
        },
    },
}

function setUseCharacterSearch(vm) {
    vm.useCharacterSearch =
        (vm.type === 'App' && vm.contentType === 'managers') ||
        (vm.type === 'Group' && vm.contentType === 'managers');
    vm.searchAdmin = vm.useCharacterSearch; // same conditions atm.
}

async function fetchDirector(vm) {
    if (vm.type !== 'Corporation' || vm.contentType !== 'groups') {
        return;
    }
    vm.directors = [];
    try {
        vm.directors = await callApi(
            apis.corporation.corporationTrackingDirector.bind(apis.corporation),
            {id: vm.typeId}
        );
    } catch { // 403 usually
    }
}
</script>

<style scoped>
    table thead.sticky th {
        position: sticky;
    }
</style>
