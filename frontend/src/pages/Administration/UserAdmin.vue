<template>

<esi-tokens :eveLogins="eveLogins" :page="'UserAdmin'" ref="esiTokensModal"></esi-tokens>

<div v-cloak class="modal fade" id="deleteCharModal" aria-labelledby="deleteCharModalTitle">
    <div class="modal-dialog">
        <div v-cloak v-if="charToDelete" class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="deleteCharModalTitle">Delete Character</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <p>
                    Are you sure you want to delete this character?<br>
                    <span class="text-warning">{{ charToDelete.name }}</span>
                </p>
                <p>If so, please choose a reason:</p>
                <div class="radio">
                    <label class="mb-3">
                        <input type="radio" name="reason" value="deleted-owner-changed" v-model="deleteReason">
                        Character Owner Changed<br>
                        <span class="text-muted small">
                            Choose this if the character was sold to another player, check the
                            <a class="external" href="https://forums.eveonline.com/c/marketplace/character-bazaar"
                               target="_blank" rel="noopener noreferrer">Character Bazaar</a>.
                            Creates a "removed character" entry.
                        </span>
                    </label>
                    <label class="mb-3">
                        <input type="radio" name="reason" value="deleted-lost-access" v-model="deleteReason">
                        Player Lost Access<br>
                        <span class="text-muted small">
                            Select this if the player has lost access to the EVE account that contains
                            this character. Creates a "removed character" entry.
                        </span>
                    </label>
                    <label class="mb-3">
                        <input type="radio" name="reason" value="deleted-manually" v-model="deleteReason">
                        Other Reason<br>
                        <span class="text-muted small">
                             Creates a "removed character" entry with the reason "deleted-manually".
                        </span>
                    </label>
                    <label>
                        <input type="radio" name="reason" value="deleted-by-admin" v-model="deleteReason">
                        Without a Trace<br>
                        <span class="text-muted small">
                            Does <em>not</em> create a "removed character" entry.
                        </span>
                    </label>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-danger" data-bs-dismiss="modal"
                        :disabled="deleteReason === ''" v-on:click="deleteCharacter()">
                    DELETE character
                </button>
            </div>
        </div>
    </div>
</div>

<div v-cloak class="modal fade" id="addCharModal" aria-labelledby="addCharModalTitle">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="addCharModalTitle">Add character to a new account</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <label>
                    Character ID: &nbsp;
                    <input type="text" pattern="[0-9]+" class="character-id" v-model="addCharId">
                </label>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-info"
                        :disabled="addCharId === '' || addCharId.match(/[^0-9]/g)"
                        v-on:click="addCharacter(addCharId)">
                    Add
                </button>
            </div>
        </div>
    </div>
</div>

<div v-bind="$attrs" class="container-fluid">

    <div class="row mb-3 mt-3">
        <div class="col-lg-12">
            <h1>User Administration</h1>
        </div>
    </div>

    <div v-cloak v-if="player" class="row">
        <div class="col-lg-4 sticky-column">
            <div class="card border-secondary mb-3" >
                <h4 class="card-header">
                    Characters
                    <button type="button" class="nc-icon-btn far fa-plus-square add-character" title="Add character"
                            @click="openAddCharacter()"></button>
                </h4>
                <div class="card-body">
                    <character-search v-on:result="onSearchResult($event)" :admin="true"></character-search>
                    <span class="text-muted small">
                        Select a character to show it's player account.
                    </span>
                </div>
                <div class="list-group">
                    <button v-for="char in searchResult" :key="char.characterId"
                        class="list-group-item list-group-item-action"
                        :class="{ active: belongsToActivePlayer(char.playerId) }"
                        @click="loadPlayer(char.playerId)">
                        {{ char.characterName }} (#{{ char.playerId }})
                    </button>
                </div>
            </div>

            <div class="card border-secondary mb-3" >
                <h4 class="card-header"><label for="roleList">Players by role</label></h4>
                <div class="card-body">
                    <p v-cloak>
                        See
                        <a class="external" :href="`${settings.repository}/blob/main/doc/API.md`"
                           target="_blank" rel="noopener noreferrer">doc/API.md</a>
                        for permissions for each role.
                    </p>
                    <select class="form-select" id="roleList"
                            v-model="activeRole" @change="getPlayerByRole(activeRole)">
                        <option value="">select a role</option>
                        <option v-for="role in availableRoles" :key="role">{{ role }}</option>
                    </select>
                </div>
                <div class="list-group">
                     <a v-for="pr in playersRole" :key="pr.id" class="list-group-item list-group-item-action"
                        :class="{ active: playerEdit && playerEdit.id === pr.id }"
                        :href="`#UserAdmin/${pr.id}`">
                        {{ pr.name }} #{{ pr.id }}
                    </a>
                </div>
            </div>
            <div class="nc-menu card border-secondary mb-3" >
                <h4 class="card-header"><label for="accountList">Player accounts ...</label></h4>
                <div class="card-body">
                    <select class="form-select" id="accountList"
                            v-model="activeList" @change="getPlayers(activeList)">
                        <option value="">select a list</option>
                        <option value="withCharacters">with characters</option>
                        <option value="withoutCharacters">without characters</option>
                    </select>
                </div>
                <div v-if="activeList !== ''" class="card-footer d-flex justify-content-between">
                    <button type="button" class="btn btn-sm btn-outline-secondary"
                            aria-label="Previous" title="Previous"
                            :disabled="playersCharsOffset === 0"
                            @click="previousPlayersPage()">
                        <span class="fas fa-chevron-left" aria-hidden="true"></span>
                    </button>
                    <div class="d-flex align-items-center gap-2">
                        <label for="userAdminListsOffset"><small>Offset:</small></label>
                        <input id="userAdminListsOffset" type="number" min="0" step="1"
                               class="form-control form-control-sm offset-input"
                               v-model="playersCharsOffsetInput" @change="applyOffsetInput()">
                    </div>
                    <button type="button" class="btn btn-sm btn-outline-secondary"
                            aria-label="Next" title="Next"
                            :disabled="playersChars.length < playersPageSize"
                            @click="nextPlayersPage()">
                         <span class="fas fa-chevron-right" aria-hidden="true"></span>
                    </button>
                </div>
                <div class="list-group border-top-0">
                    <a v-for="emptyAcc in playersChars" :key="emptyAcc.id"
                       class="list-group-item list-group-item-action"
                       :class="{ active: playerEdit && playerEdit.id === emptyAcc.id }"
                       :href="`#UserAdmin/${emptyAcc.id}`">
                        {{ emptyAcc.name }} #{{ emptyAcc.id }}
                    </a>
                </div>
            </div>
        </div>

        <div v-cloak v-if="playerEdit" class="col-lg-8">
            <div class="card border-secondary mb-3" >
                <h3 class="card-header">
                    Player Account:
                    {{ playerEdit.name }} #{{ playerEdit.id }}
                    <span class="update-account">
                        <button v-cloak v-if="playerEdit && playerEdit.characters.length > 0"
                                type="button" class="nc-icon-btn fas fa-cloud-arrow-down"
                                aria-label="Update characters and groups"
                                @click="updatePlayer"
                                title="Update characters and groups"></button>
                        &nbsp;
                        <button v-cloak v-if="playerEdit && playerEdit.characters.length > 0"
                                type="button" class="nc-icon-btn fas fa-users-gear"
                                aria-label="Update service accounts"
                                @click="updateServices"
                                title="Update service accounts"></button>
                    </span>
                </h3>

                <div v-cloak v-if="playerEdit" class="card-body">
                    <h4 id="user_admin_table_roles">Roles</h4>
                    <div class="input-group mb-1">
                        <label class="input-group-text" for="userAdminSelectRole">Add role</label>
                        <select class="form-select" v-model="newRole" id="userAdminSelectRole">
                            <option value="">Select role ...</option>
                            <option v-for="role in assignableRoles" :key="role" v-bind:value="role">
                                {{ role }}
                            </option>
                        </select>
                    </div>

                    <table class="table table-hover nc-table-sm" aria-labelledby="user_admin_table_roles">
                        <thead>
                            <tr>
                                <th scope="col">Role</th>
                                <th scope="col">Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="role in playerEditRoles" :key="role">
                                <td>{{ role }}</td>
                                <td>
                                    <button v-if="autoRoles.indexOf(role) === -1"
                                            type="button" class="btn btn-danger btn-sm me-5"
                                            :disabled="role === 'user-admin' && playerEdit.id === player.id"
                                            v-on:click="removeRole(role)">
                                        <span role="img" class="fas fa-minus-circle"></span>
                                        remove
                                    </button>
                                    <span v-if="autoRoles.indexOf(role) !== -1" class="text-muted">
                                        automatically assigned
                                    </span>
                                </td>
                            </tr>
                        </tbody>
                    </table>

                    <hr>

                    <h4>Account Status</h4>
                    <p>
                        {{ playerEdit.status === 'standard' ? 'standard' : 'manually managed' }}
                        <span v-if="h.hasRole('user-manager')" class="text-muted">
                            (change here:
                            <a :href="`#PlayerManagement/${playerEdit.id}`">Player Management</a>)
                        </span>
                    </p>

                    <hr>

                    <h4>
                        <span id="user_admin_table_characters">Characters</span>
                        <button type="button" class="nc-icon-btn copy-characters fa-regular fa-copy"
                                aria-label="Copy character list to clipboard."
                                title="Copy character list to clipboard."
                                @click="copyCharacterList"></button>
                    </h4>
                    <div class="table-responsive">
                        <table class="table table-hover nc-table-sm" aria-labelledby="user_admin_table_characters">
                            <thead>
                                <tr>
                                    <th scope="col">Name</th>
                                    <th scope="col">Corporation</th>
                                    <th scope="col">Alliance</th>
                                    <th scope="col">Main</th>
                                    <th scope="col">Created*</th>
                                    <th scope="col">ESI Tokens</th>
                                    <th scope="col">Last updated*</th>
                                    <th scope="col">Action</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr v-for="character in playerEdit.characters" :key="character.id">
                                    <td>
                                        <a class="external" :href="'https://evewho.com/character/' + character.id"
                                           title="Eve Who" target="_blank" rel="noopener noreferrer">
                                            {{ character.name }}</a>&nbsp;
                                        <character-name-changes :character="character"></character-name-changes>
                                    </td>
                                    <td>
                                        <span v-if="character.corporation">
                                            [{{ character.corporation.ticker }}]
                                            {{ character.corporation.name }}
                                        </span>
                                    </td>
                                    <td>
                                        <span v-if="character.corporation && character.corporation.alliance">
                                            [{{ character.corporation.alliance.ticker }}]
                                            {{ character.corporation.alliance.name }}
                                        </span>
                                    </td>
                                    <td>{{ character.main }}</td>
                                    <td>
                                        <span v-if="character.created">
                                            {{ U.formatDate(character.created) }}
                                        </span>
                                    </td>
                                    <td>
                                        <button type="button" class="btn btn-info btn-sm mt-1"
                                                v-on:click="showEsiTokens(character)">Show</button>
                                    </td>
                                    <td>
                                        <span v-if="character.lastUpdate">
                                            {{ U.formatDate(character.lastUpdate) }}
                                        </span>
                                    </td>
                                    <td>
                                        <button type="button" class="btn btn-danger btn-sm mt-1"
                                                :disabled="authChar.id === character.id"
                                                v-on:click="askDeleteChar(character.id, character.name)">
                                            Delete
                                        </button>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                    <p class="small text-muted">* Time is GMT</p>

                    <div>
                        <h4 id="user_admin_table_moved_characters">Moved Characters</h4>
                        <div class="table-responsive">
                            <table class="table table-hover nc-table-sm"
                                   aria-labelledby="user_admin_table_moved_characters">
                                <thead>
                                    <tr>
                                        <th scope="col">Character Name</th>
                                        <th scope="col">Date moved (GMT)</th>
                                        <th scope="col">Action</th>
                                        <th scope="col">Old/New Player</th>
                                        <th scope="col">Deleted by</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr v-for="(movedCharacter, index) in characterMovements" :key="index">
                                        <td>
                                            <a class="external" target="_blank" rel="noopener noreferrer"
                                               :href="`https://evewho.com/character/${movedCharacter.characterId}`"
                                               title="Eve Who">{{ movedCharacter.characterName }}</a>
                                        </td>
                                        <td>
                                            <span v-if="movedCharacter.removedDate">
                                                {{ U.formatDate(movedCharacter.removedDate) }}
                                            </span>
                                        </td>
                                        <td>{{ movedCharacter.reason }}</td>
                                        <td>
                                            <a v-if="movedCharacter.playerName"
                                               :href="`#UserAdmin/${movedCharacter.playerId}`">
                                                {{ movedCharacter.playerName }} #{{ movedCharacter.playerId }}
                                            </a>
                                        </td>
                                        <td>
                                            <a v-if="movedCharacter.deletedBy"
                                               :href="`#UserAdmin/${movedCharacter.deletedBy.id}`">
                                                {{ movedCharacter.deletedBy.name }} #{{ movedCharacter.deletedBy.id }}
                                            </a>
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </div>

                    <h4 id="user_admin_table_group_membership">Group Membership</h4>
                    <p v-if="playerEditDeactivated.withoutDelay" class="small text-info">
                        <span v-if="playerEditDeactivated.withDelay">
                            Groups for this account <strong>are disabled</strong>
                        </span>
                        <span v-else-if="playerEditDeactivated.withoutDelay">
                            Groups for this account <strong>will be disabled</strong> soon
                        </span>
                        because one or more characters do not have a valid ESI token.
                    </p>
                    <div class="table-responsive">
                        <table class="table table-hover nc-table-sm"
                               aria-labelledby="user_admin_table_group_membership">
                            <thead>
                                <tr>
                                    <th scope="col">ID</th>
                                    <th scope="col">Name</th>
                                    <th scope="col">Visibility</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr v-for="group in playerEdit.groups" :key="group.id">
                                    <td>{{ group.id }}</td>
                                    <td>
                                        <a v-if="h.hasRole('group-admin')"
                                           :href="`#GroupAdmin/${group.id}/members`"
                                           title="Group Administration">{{ group.name }}</a>
                                        <span v-else>{{ group.name }}</span>
                                    </td>
                                    <td>{{ group.visibility }}</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>

                    <h4 id="user_admin_table_group_manager">Group Manager</h4>
                    <div class="table-responsive">
                        <table class="table table-hover nc-table-sm" aria-labelledby="user_admin_table_group_manager">
                            <thead>
                                <tr>
                                    <th scope="col">ID</th>
                                    <th scope="col">Name</th>
                                    <th scope="col">Visibility</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr v-for="managerGroup in playerEdit.managerGroups" :key="managerGroup.id">
                                    <td>{{ managerGroup.id }}</td>
                                    <td>
                                        <a v-if="h.hasRole('group-admin')"
                                           :href="`#GroupAdmin/${managerGroup.id}/managers`"
                                           title="Group Administration">{{ managerGroup.name }}</a>
                                        <span v-else>{{ managerGroup.name }}</span>
                                    </td>
                                    <td>{{ managerGroup.visibility }}</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>

                    <h4 id="user_admin_table_app_manager">App Manager</h4>
                    <table class="table table-hover nc-table-sm" aria-labelledby="user_admin_table_app_manager">
                        <thead>
                            <tr>
                                <th scope="col">ID</th>
                                <th scope="col">Name</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="managerApp in playerEdit.managerApps" :key="managerApp.id">
                                <td>{{ managerApp.id }}</td>
                                <td>
                                    <a v-if="h.hasRole('app-admin')"
                                       :href="`#AppAdmin/${managerApp.id}/managers`"
                                       title="App Administration">{{ managerApp.name }}</a>
                                    <span v-else>{{ managerApp.name }}</span>
                                </td>
                            </tr>
                        </tbody>
                    </table>

                    <h4><span id="user_admin_table_service_accounts">Service Accounts</span> *</h4>
                    <div class="table-responsive">
                        <table class="table table-hover nc-table-sm"
                               aria-labelledby="user_admin_table_service_accounts"
                               aria-describedby="user_admin_table_service_accounts_description"
                        >
                            <thead>
                                <tr>
                                    <th scope="col">Service</th>
                                    <th scope="col">Character</th>
                                    <th scope="col">Username</th>
                                    <th scope="col">Display Name</th>
                                    <th scope="col">Status</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr v-for="serviceAccount in playerEdit.serviceAccounts"
                                    :key="`${serviceAccount.serviceId}-${serviceAccount.characterId}`">
                                    <td>[{{ serviceAccount.serviceId }}] {{ serviceAccount.serviceName }}</td>
                                    <td>
                                        [{{ serviceAccount.characterId }}]
                                        {{ characterName(serviceAccount.characterId) }}
                                    </td>
                                    <td>{{ serviceAccount.username }}</td>
                                    <td>{{ serviceAccount.name }}</td>
                                    <td>{{ serviceAccount.status }}</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                    <div class="small">*
                        <span id="user_admin_table_service_accounts_description">
                            This includes accounts from deactivated plugins.
                        </span>
                    </div>

                </div> <!-- card-body -->
            </div> <!-- card -->
        </div> <!-- col -->
    </div> <!-- row -->
</div>
</template>

<script>
import {toRef} from "vue";
import {Modal, Tooltip} from "bootstrap";
import {apis, callApi} from "../../classes/NeucoreApi";
import Character from "../../classes/Character";
import Data from "../../classes/Data";
import Player from "../../classes/Player";
import Util from "../../classes/Util";
import Helper from "../../classes/Helper";
import CharacterSearch from '../../components/CharacterSearch.vue';
import CharacterNameChanges from '../../components/CharacterNameChanges.vue';
import EsiTokens from '../../components/EsiTokens.vue';

export default {
    components: {
        CharacterSearch,
        CharacterNameChanges,
        EsiTokens,
    },

    inject: ['store'],

    props: {
        route: Array,
        authChar: Object, // logged-in character
    },

    data() {
        return {
            U: Util,
            h: new Helper(this),

            settings: toRef(this.store.state, 'settings'),
            player: toRef(this.store.state, 'player'),

            playersRole: [],
            playersChars: [],
            playersCharsOffset: 0,
            playersCharsOffsetInput: 0,
            playersPageSize: 800,
            activeRole: '',
            activeList: '',
            playerId: null, // player ID from route
            characterMovements: [],

            playerEdit: null, // player being edited

            eveLogins: null,

            playerEditDeactivated: {},
            availableRoles: Data.userRoles,
            autoRoles: [
                'app-manager',
                'group-manager',
                'tracking',
                'watchlist',
                'watchlist-manager',
            ],
            newRole: '',
            searchResult: [],

            deleteCharModal: null,
            charToDelete: null,
            deleteReason: '',

            addCharModal: null,
            addCharId: '',
        }
    },

    computed: {
        assignableRoles() {
            return this.availableRoles.filter(role =>
                !this.h.hasRole(role, this.playerEdit) &&
                this.autoRoles.indexOf(role) === -1
            );
        },

        playerEditRoles() {
            return this.playerEdit.roles.filter(role => role !== 'user');
        },
    },

    mounted() {
        window.scrollTo(0,0);
        this.setPlayerId();

        getEveLogins(this);
    },

    updated() {
        document.querySelectorAll('[data-bs-toggle="tooltip"]').forEach(tooltip => {
            if (tooltip.dataset.tooltipInit !== '1') {
                tooltip.dataset.tooltipInit = '1';
                return new Tooltip(tooltip);
            }
        });
    },

    watch: {
        route() {
            this.setPlayerId();
        },

        playerId() {
            if (this.playerId) {
                getPlayer(this);
            }
        },

        newRole() {
            if (this.playerEdit && this.newRole) {
                this.addRole(this.newRole);
                this.newRole = '';
            }
        },
    },

    methods: {
        setPlayerId() {
            this.playerId = this.route[1] ? Number.parseInt(this.route[1], 10) : null;
        },

        belongsToActivePlayer(playerId) {
            if (!this.playerEdit) {
                return false;
            }
            return this.playerEdit.id === playerId;
        },

        characterName(characterId) {
            for (const character of this.playerEdit.characters) {
                if (characterId === character.id) {
                    return character.name;
                }
            }
            return '';
        },

        loadPlayer(playerId) {
            window.location.hash = `#UserAdmin/${playerId}`;
        },

        onSearchResult(result) {
            this.searchResult = result;
            if (result.length > 0) {
                this.playersRole = [];
                this.playersChars = [];
                this.playersCharsOffset = 0;
                this.activeRole = '';
                this.activeList = '';
            }
        },

        getPlayerByRole(roleName) {
            if (roleName === '') {
                this.playersRole = [];
                return;
            }
            this.activeList = '';
            this.playersChars = [];
            this.playersCharsOffset = 0;
            this.searchResult = [];
            callApi(apis.player.withRole.bind(apis.player), {name: roleName})
                .then(data => {
                    this.playersRole = data;
                })
                .catch(() => {
                });
        },

        async getPlayers(listName, offset = 0) {
            if (listName === '') {
                this.playersChars = [];
                this.playersCharsOffset = 0;
                this.playersCharsOffsetInput = 0;
                return;
            }
            this.activeRole = '';
            this.playersRole = [];
            this.searchResult = [];
            let fn;
            if (listName === 'withCharacters') {
                fn = apis.player.withCharacters.bind(apis.player);
            } else if (listName === 'withoutCharacters') {
                fn = apis.player.withoutCharacters.bind(apis.player);
            }
            if (!fn) {
                return;
            }

            try {
                this.playersChars = await callApi(fn, {limit: this.playersPageSize, offset: offset});
                this.playersCharsOffset = offset;
                this.playersCharsOffsetInput = offset;
            } catch {
                this.playersCharsOffsetInput = this.playersCharsOffset;
            }
        },

        nextPlayersPage() {
            void this.getPlayers(this.activeList, this.playersCharsOffset + this.playersPageSize);
        },

        previousPlayersPage() {
            void this.getPlayers(this.activeList, Math.max(0, this.playersCharsOffset - this.playersPageSize));
        },

        applyOffsetInput() {
            const raw = `${this.playersCharsOffsetInput}`.trim();
            const offset = Number(raw);
            if (raw === '' || !Number.isInteger(offset) || offset < 0) {
                this.playersCharsOffsetInput = this.playersCharsOffset;
                return;
            }
            void this.getPlayers(this.activeList, offset);
        },

        addRole(roleName) {
            void this.changePlayerAttribute('userPlayerAddRole', roleName);
        },

        removeRole(roleName) {
            void this.changePlayerAttribute('userPlayerRemoveRole', roleName);
        },

        async changePlayerAttribute(method, param) {
            if (!this.playerEdit) {
                return;
            }
            const playerId = this.playerEdit.id;

            let fn;
            let on400;
            if (method === 'userPlayerAddRole') {
                fn = apis.player.userPlayerAddRole.bind(apis.player);
                on400 = Data.messages.errorRoleRequiredGroup;
            } else if (method === 'userPlayerRemoveRole') {
                fn = apis.player.userPlayerRemoveRole.bind(apis.player);
            }
            if (!fn) {
                return;
            }

            try {
                await callApi(fn, {id: playerId, name: param});
            } catch (error) {
                if (error.status === 400 && on400) {
                    this.h.message(on400, 'warning');
                } else {
                    return;
                }
            }

            getPlayer(this);
            if (playerId === this.player.id) {
                this.emitter.emit('playerChange');
            }
        },

        updatePlayer() {
            if (!this.playerEdit) {
                return;
            }
            new Player(this).updatePlayer(this.playerEdit, () => {
                getPlayer(this)
            });
        },

        updateServices() {
            if (!this.playerEdit) {
                return;
            }
            void new Player(this).updateServices(this.playerEdit, () => {
                getPlayer(this)
            });
        },

        copyCharacterList() {
            this.h.copyCharacterList(this.playerEdit.characters);
        },

        showEsiTokens(character) {
            this.$refs.esiTokensModal.showModal(character);
        },

        askDeleteChar(characterId, characterName) {
            this.charToDelete = {
                id: characterId,
                name: characterName,
            };
            this.deleteReason = '';
            this.deleteCharModal = new Modal('#deleteCharModal');
            this.deleteCharModal.show();
        },

        deleteCharacter() {
            const character = (new Character(this));
            void character.deleteCharacter(this.charToDelete.id, this.deleteReason, () => {
                getPlayer(this);
                if (this.playerEdit.id === this.player.id) {
                    void character.updateCharacter(this.authChar.id, () => {
                        this.emitter.emit('playerChange');
                    });
                }
            });
            if (this.deleteCharModal) {
                this.deleteCharModal.hide();
            }
            this.charToDelete = null;
        },

        openAddCharacter() {
            this.addCharId = '';
            this.addCharModal = new Modal('#addCharModal');
            this.addCharModal.show();
        },

        addCharacter(id) {
            // success (201) is handled directly, errors branch on the status code
            return callApi(apis.character.userCharacterAdd.bind(apis.character), {id: id})
                .then(() => {
                    this.h.message('Account with character created.', 'success', 2500);
                    this.addCharModal.hide();
                }, error => this.addCharacterResult(error.response));
        },

        addCharacterResult(response) {
            if (response.statusCode === 403) {
                this.h.message('Forbidden.', 'warning');
            } else if (response.statusCode === 404) {
                this.h.message('Character not found.', 'warning');
            } else if (response.statusCode === 409) {
                this.h.message('The character already exists.', 'warning');
            } else if (response.statusCode === 500) {
                this.h.message(JSON.parse(response.text), 'danger');
            }
        },
    },
}

function getPlayer(vm) {
    callApi(apis.player.showById.bind(apis.player), {id: vm.playerId})
        .then(data => {
            vm.playerEdit = data;
            vm.characterMovements = Character.buildCharacterMovements(data);
        })
        .catch(() => {
            vm.playerEdit = null;
        });

    callApi(apis.player.groupsDisabledById.bind(apis.player), {id: vm.playerId})
        .then(data => {
            vm.playerEditDeactivated = data;
        })
        .catch(() => {
        });
}

function getEveLogins(vm) {
    callApi(apis.settings.userSettingsEveLoginList.bind(apis.settings))
        .then(data => {
            vm.eveLogins = data;
        })
        .catch(() => {
        });
}
</script>

<style scoped>
    .update-account,
    .add-character,
    .copy-characters {
        float: right;
    }

    .character-id:invalid {
        border: 1px solid red;
    }

    .offset-input {
        max-width: 6rem;
        text-align: center;
    }
</style>
