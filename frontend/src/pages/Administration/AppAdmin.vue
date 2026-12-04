<template>
<div class="container-fluid">

    <edit :type="'App'" ref="editModal"
          :functionCreate="create"
          :functionDelete="deleteIt"
          :functionRename="rename"></edit>

    <div class="row mb-3 mt-3">
        <div class="col-lg-12">
            <h1>App Administration</h1>
        </div>
    </div>

    <div class="row">
        <div class="col-lg-4 sticky-column">
            <div class="nc-menu card border-secondary mb-3" >
                <h4 class="card-header">
                    Apps
                    <span class="far fa-plus-square add-app" title="Add application"
                          @mouseover="U.addHighlight" @mouseleave="U.removeHighlight"
                       v-on:click="showCreateAppModal()"></span>
                </h4>
                <div class="list-group">
                    <span v-for="app in apps" class="nc-list-item-wrap" :class="{ active: appId === app.id }">
                        <a class="list-group-item list-group-item-action"
                           :class="{ active: appId === app.id }"
                           :href="`#AppAdmin/${app.id}/${contentType}`">
                            {{ app.name }}
                        </a>
                        <span class="entity-actions">
                            <span role="img" aria-label="Edit" title="Edit"
                                  class="fa-regular fa-pen-to-square me-1"
                                  @mouseover="(ele) => U.addHighlight(ele, 'warning')"
                                  @mouseleave="(ele) => U.removeHighlight(ele, 'warning')"
                                  v-on:click="showRenameAppModal(app)"></span>
                            <span role="img" aria-label="Delete" title="Delete"
                                  class="far fa-trash-alt me-1"
                                  @mouseover="(ele) => U.addHighlight(ele, 'danger')"
                                  @mouseleave="(ele) => U.removeHighlight(ele, 'danger')"
                                  v-on:click="showDeleteAppModal(app)"></span>
                        </span>
                    </span>
                </div>
            </div>
        </div>
        <div v-cloak v-if="appId" class="col-lg-8">
            <div class="card border-secondary mb-3" >
                <h4 class="card-header">{{appName}}</h4>
            </div>
            <ul class="nc-nav nav nav-pills nav-fill">
                <li class="nav-item">
                    <a class="nav-link"
                       :class="{ 'active': contentType === 'managers' }"
                       :href="`#AppAdmin/${appId}/managers`">Managers</a>
                </li>
                <li class="nav-item">
                    <a class="nav-link"
                       :class="{ 'active': contentType === 'groups' }"
                       :href="`#AppAdmin/${appId}/groups`">Groups</a>
                </li>
                <li class="nav-item">
                    <a class="nav-link"
                       :class="{ 'active': contentType === 'corporations' }"
                       :href="`#AppAdmin/${appId}/corporations`">Corporations</a>
                </li>
                <li class="nav-item">
                    <a class="nav-link"
                       :class="{ 'active': contentType === 'accessGroups' }"
                       :href="`#AppAdmin/${appId}/accessGroups`">Access Groups</a>
                </li>
                <li class="nav-item">
                    <a class="nav-link"
                       :class="{ 'active': contentType === 'roles' }"
                       :href="`#AppAdmin/${appId}/roles`">Roles</a>
                </li>
                <li class="nav-item">
                    <a class="nav-link"
                       :class="{ 'active': contentType === 'eveLogins' }"
                       :href="`#AppAdmin/${appId}/eveLogins`">EVE Logins</a>
                </li>
            </ul>

            <admin v-cloak v-if="appId" ref="admin"
                   :contentType="contentType" :typeId="appId"
                   :type="'App'" :searchCurrentOnly="true"></admin>

        </div>
    </div>
</div>
</template>

<script>
import {apis, callApi, callApiWithResponse} from "../../classes/NeucoreApi";
import Helper from "../../classes/Helper";
import Util from "../../classes/Util";
import Edit  from '../../components/EntityEdit.vue';
import Admin from '../../components/EntityRelationEdit.vue';

export default {
    components: {
        Edit,
        Admin,
    },

    props: {
        route: Array,
    },

    data() {
        return {
            h: new Helper(this),
            U: Util,
            apps: [],
            appId: null, // current app
            appName: '',
            contentType: '',
        }
    },

    mounted() {
        window.scrollTo(0,0);
        getApps(this);
        setAppIdAndContentType(this);
    },

    watch: {
        route() {
            setAppIdAndContentType(this);
        },
    },

    methods: {
        showCreateAppModal() {
            this.$refs.editModal.showCreateModal();
        },

        showDeleteAppModal(app) {
            this.$refs.editModal.showDeleteModal(app);
        },

        showRenameAppModal(app) {
            this.$refs.editModal.showEditModal(app);
        },

        async create(name) {
            try {
                const {data} = await callApiWithResponse(apis.app.create.bind(apis.app), name);
                this.$refs.editModal.hideModal();
                this.h.message('App created.', 'success');
                window.location.hash = `#AppAdmin/${data.id}`;
                getApps(this);
            } catch (error) {
                if (error.status === 409) {
                    this.h.message('An app with this name already exists.', 'error');
                } else if (error.status === 400) {
                    this.h.message('Invalid name.', 'error');
                } else {
                    this.h.message('Error creating app.', 'error');
                }
            }
        },

        async deleteIt(id) {
            try {
                await callApi(apis.app.callDelete.bind(apis.app), id);
                this.$refs.editModal.hideModal();
                this.h.message('App deleted.', 'success');
                window.location.hash = '#AppAdmin';
                this.emitter.emit('playerChange'); // current player could have been a manager
                this.appId = null;
                this.contentType = '';
                getApps(this);
            } catch {
                this.h.message('Error deleting app', 'error');
            }
        },

        async rename(id, name) {
            return callApiWithResponse(apis.app.rename.bind(apis.app), id, name)
                .then(() => {
                    this.h.message('App renamed.', 'success');
                    this.$refs.editModal.hideModal();
                    this.emitter.emit('playerChange');
                    getApps(this);
                })
                .catch(error => {
                    if (error.status === 409) {
                        this.h.message('An app with this name already exists.', 'error');
                    } else if (error.status === 400) {
                        this.h.message('Invalid app name.', 'error');
                    } else {
                        this.h.message('Error renaming app.', 'error');
                    }
                });
        },
    },
}

function setAppIdAndContentType(vm) {
    vm.appId = vm.route[1] ? parseInt(vm.route[1], 10) : null;
    if (vm.appId) {
        setAppName(vm);
        vm.contentType = vm.route[2] ? vm.route[2] : 'managers';
    }
}

function getApps(vm) {
    callApi(apis.app.userAppAll.bind(apis.app))
        .then(data => {
            vm.apps = data;
            setAppName(vm);
        })
        .catch(() => { // 403 usually
        });
}

function setAppName(vm) {
    const activeApp = vm.apps.filter(app => app.id === vm.appId);
    if (activeApp.length === 1) { // not yet there on page refresh
        vm.appName = activeApp[0].name;
    }
}

</script>

<style scoped>
    .add-app {
        float: right;
        cursor: pointer;
    }
</style>
