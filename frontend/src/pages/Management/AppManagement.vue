<template>
    <div class="container-fluid">
        <div class="row mb-3 mt-3">
            <div class="col-lg-12">
                <h1>App Management</h1>
            </div>
        </div>
        <div class="row">
            <div class="col-lg-4 sticky-column">
                <div class="nc-menu card border-secondary mb-3" >
                    <h2 class="card-header">Apps</h2>
                    <div v-cloak v-if="player" class="list-group">
                        <a
                            v-for="playerApp in player.managerApps"
                            :key="playerApp.id"
                            class="list-group-item list-group-item-action"
                            :class="{ active: app && app.id === playerApp.id }"
                            :href="`#AppManagement/${playerApp.id}`">
                            {{ playerApp.name }}
                        </a>
                    </div>
                </div>
            </div>
            <div class="col-lg-8">
                <div class="card border-secondary mb-3">
                    <h2 class="card-header">
                        Details
                    </h2>
                    <div v-cloak v-if="app" class="card-body">
                        <p>ID: {{ app.id }}</p>
                        <p>Name: {{ app.name }}</p>

                        <hr>

                        <h3>Application Secret</h3>
                        <p class="card-text">
                            Here you can generate a new application secret.
                            This will <em>invalidate</em> the existing secret.<br>
                            See also
                            <a v-cloak class="external" target="_blank" rel="noopener noreferrer"
                               :href="`${settings.repository}/blob/main/doc/Documentation.md#authentication`">
                                Authentication for applications</a>.
                        </p>
                        <p>
                            <button type="button" class="btn btn-warning" v-on:click="generateSecret()">
                                Generate new secret
                            </button>
                        </p>
                        <div v-cloak v-if="secret" class="alert alert-secondary mt-4">
                            <code>{{ secret }}</code>
                        </div>
                        <p v-cloak v-if="secret" class="card-text">
                            Please make a note of the new secret, it is not retrievable again!
                        </p>

                        <hr>

                        <h3 id="app_management_table_groups">Groups</h3>
                        <div class="table-responsive">
                            <table class="table table-hover nc-table-sm" aria-labelledby="app_management_table_groups">
                                <thead>
                                    <tr>
                                        <th scope="col">ID</th>
                                        <th scope="col">Name</th>
                                        <th scope="col">visibility</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr v-for="group in app.groups" :key="group.id">
                                        <td>{{ group.id }}</td>
                                        <td>{{ group.name }}</td>
                                        <td>{{ group.visibility }}</td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>

                        <h3 id="app_management_table_corporations">Corporations</h3>
                        <div class="table-responsive">
                            <table class="table table-hover nc-table-sm"
                                   aria-labelledby="app_management_table_corporations">
                                <thead>
                                    <tr>
                                        <th scope="col">EVE ID</th>
                                        <th scope="col">Ticker</th>
                                        <th scope="col">Name</th>
                                        <th scope="col">Alliance</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr v-for="corp in app.corporations" :key="corp.id">
                                        <td>{{ corp.id }}</td>
                                        <td>{{ corp.ticker }}</td>
                                        <td>
                                            <a class="external" target="_blank" rel="noopener noreferrer"
                                               :href="`https://evewho.com/corporation/${corp.id}`">{{ corp.name }}</a>
                                        </td>
                                        <td>
                                            <a v-if="corp.alliance" class="external" target="_blank"
                                               rel="noopener noreferrer"
                                               :href="`https://evewho.com/alliance/${corp.alliance.id}`">
                                                [{{ corp.alliance.ticker }}] {{ corp.alliance.name }}</a>
                                            <span v-else class="text-muted">—</span>
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>

                        <h3 id="app_management_table_access_groups">Access Groups</h3>
                        <div class="table-responsive">
                            <table class="table table-hover nc-table-sm"
                                   aria-labelledby="app_management_table_access_groups">
                                <thead>
                                    <tr>
                                        <th scope="col">ID</th>
                                        <th scope="col">Name</th>
                                        <th scope="col">visibility</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr v-for="group in app.accessGroups" :key="group.id">
                                        <td>{{ group.id }}</td>
                                        <td>{{ group.name }}</td>
                                        <td>{{ group.visibility }}</td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>

                        <h3 id="app_management_table_roles">Roles</h3>
                        <table class="table table-hover nc-table-sm" aria-labelledby="app_management_table_roles">
                            <thead>
                                <tr>
                                    <th scope="col">Name</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr v-for="role in appRoles" :key="role">
                                    <td>{{ role }}</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>

                </div> <!-- card -->
            </div> <!-- col -->
        </div> <!-- row  -->
    </div>
</template>

<script>
import {toRef} from "vue";
import {apis, callApi} from "../../classes/NeucoreApi";

export default {
    inject: ['store'],

    props: {
        route: Array,
    },

    data() {
        return {
            settings: toRef(this.store.state, 'settings'),
            player: toRef(this.store.state, 'player'),
            app: null,
            secret: null,
        }
    },

    computed: {
        appRoles() {
            return this.app.roles.filter(role => role !== 'app');
        }
    },

    mounted() {
        window.scrollTo(0,0);
    },

    watch: {
        route() {
            this.setRoute();
        },

        player() {
            this.setRoute();
        }
    },

    methods: {
        setRoute() {
            this.secret = null;
            this.app = null;

            const appId = this.route[1] ? Number.parseInt(this.route[1], 10) : null;
            if (appId && this.isManagerOf(appId)) {
                void this.getApp(appId);
            }
        },

        /**
         * Check if player is manager of requested app.
         * (app-admins may see other apps, but cannot change the secret)
         *
         * @param appId
         * @returns {boolean}
         */
        isManagerOf(appId) {
            let isManager = false;
            for (const app of this.player.managerApps) {
                if (app.id === appId) {
                    isManager = true;
                }
            }
            return isManager;
        },

        async getApp(id) {
            try {
                this.app = await callApi(apis.app.userAppShow.bind(apis.app), {id: id});
            } catch (e) { // 403 usually
            }
        },

        async generateSecret() {
            try {
                this.secret = await callApi(apis.app.userAppChangeSecret.bind(apis.app), {id: this.app.id});
            } catch (e) { // 403 usually
            }
        },
    },
}
</script>
