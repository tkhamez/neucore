<template>
<div class="container-fluid">

    <edit :type="'Plugin'" ref="editModal"
          :functionCreate="create"
          :functionDelete="deleteIt"
          :functionRename="rename"></edit>

    <markdown-help-modal></markdown-help-modal>

    <div class="row mt-3">
        <div class="col-lg-12">
            <h1>Plugin Administration</h1>
        </div>
    </div>

    <div class="row mt-3">
        <div class="col-lg-4 sticky-column">
            <div class="nc-menu card border-secondary mb-3">
                <h4 class="card-header">
                    Plugins
                    <span class="far fa-plus-square add-plugin" title="Add group"
                          @mouseover="U.addHighlight" @mouseleave="U.removeHighlight"
                          v-on:click="showCreateModal()"></span>
                </h4>
                <div class="list-group">
                    <span v-for="plugin in plugins" :key="plugin.id" class="nc-list-item-wrap"
                          :class="{ active: activePlugin && activePlugin.id === plugin.id }">
                        <a class="list-group-item list-group-item-action"
                           :class="{ active: activePlugin && activePlugin.id === plugin.id }"
                           :href="`#PluginAdmin/${plugin.id}`">
                            {{ plugin.name }}
                        </a>
                        <span class="entity-actions">
                            <span role="img" aria-label="Edit" title="Edit"
                                  class="fa-regular fa-pen-to-square me-1"
                                  @mouseover="(ele) => U.addHighlight(ele, 'warning')"
                                  @mouseleave="(ele) => U.removeHighlight(ele, 'warning')"
                                  v-on:click="showEditModal(plugin)"></span>
                            <span role="img" aria-label="Delete" title="Delete"
                                  class="far fa-trash-alt me-1"
                                  @mouseover="(ele) => U.addHighlight(ele, 'danger')"
                                  @mouseleave="(ele) => U.removeHighlight(ele, 'danger')"
                                  v-on:click="showDeleteModal(plugin)"></span>
                        </span>
                    </span>
                </div>
            </div>
        </div>

        <div v-if="activePlugin" v-cloak class="col-lg-8">
            <div class="card border-secondary mb-3" >
                <h4 class="card-header">{{ activePlugin.name }}</h4>
            </div>
            <div class="card border-secondary mb-3">
                <div v-cloak class="card-body">
                    <h5>Configuration</h5>

                    <p class="small">Plugin URL: <a :href="pluginUrl">{{ pluginUrl }}</a></p>

                    <label class="col-form-label w-100 mb-3">
                        Plugin
                        <select class="form-select" v-model="activePlugin.configurationDatabase.directoryName"
                                v-on:change="updateConfiguration()">
                            <option value=""></option>
                            <option v-for="option in configurations" :key="option.directoryName" v-bind:value="option.directoryName">
                                [{{ option.types.join(',') }}]
                                {{ option.name }} ({{ option.directoryName }})
                            </option>
                        </select>
                        <span class="form-text lh-sm d-block text-warning">
                            Attention: changing this will update the "Presets" values below
                            with the default values from the plugin.
                        </span>
                    </label>

                    <div class="form-check mb-2">
                        <label class="form-check-label" for="configActive">
                            Active<br>
                            <span class="form-text lh-sm d-block">
                                Uncheck to disable for cron job and hide from users. The plugin URL will also only
                                work for active plugins.
                            </span>
                        </label>
                        <input class="form-check-input" type="checkbox" id="configActive" :disabled="!formEnabled"
                               v-model="activePlugin.configurationDatabase.active">
                    </div>

                    <div class="col-form-label w-100 mb-2">
                        Required Groups
                        <multiselect v-model="requiredGroups" :options="allGroups" label="name" track-by="id"
                                     :disabled="!formEnabled"
                                     :multiple="true" :loading="false" :searchable="true" placeholder="Select groups">
                        </multiselect>
                        <div class="form-text lh-sm">
                            Groups that an account must have (one of them) to see this plugin. This is also passed
                            to the plugin so accounts can be removed if a player loses all groups.
                        </div>
                    </div>

                    <fieldset class="border p-2 mb-3">
                        <legend class="float-none w-auto p-2 mb-0 fs-6">Presets</legend>
                        <p class="small">
                            The following configuration values can optionally be preset by the plugin and
                            overwritten here.
                        </p>

                        <div v-cloak v-if="isService">
                            <p class="mb-0">Link Buttons</p>
                            <small class="text-muted">
                                Placeholders for URL: {plugin_id}, {username}, {password}, {email}
                            </small>
                            <br>
                            <div class="row mb-2" v-for="(url, idx) in URLs" :key="idx">
                                <label class="text-muted col-sm-2 col-form-label" :for="`configUrl${idx}`">URL</label>
                                <div class="col-sm-10">
                                    <!--suppress HtmlFormInputWithoutLabel -->
                                    <input type="text" class="form-control" :id="`configUrl${idx}`" v-model="url.url">
                                </div>
                                <label class="text-muted col-sm-2 col-form-label" :for="`configTitle${idx}`">
                                    Title
                                </label>
                                <div class="col-sm-10">
                                    <!--suppress HtmlFormInputWithoutLabel -->
                                    <input type="text" class="form-control" :id="`configTitle${idx}`"
                                           v-model="url.title">
                                </div>
                                <label class="text-muted col-sm-2 col-form-label" :for="`configTarget${idx}`">
                                    Target
                                </label>
                                <div class="col-sm-10">
                                    <!--suppress HtmlFormInputWithoutLabel -->
                                    <input type="text" class="form-control" :id="`configTarget${idx}`"
                                           v-model="url.target">
                                </div>
                            </div>
                            <button class="btn btn-sm btn-primary mb-2" v-on:click.prevent="addUrl()"
                                    :disabled="!formEnabled">Add link</button><br>
                            <small class="text-muted">Note: To remove a link button clear all fields and save.</small>
                        </div>

                        <label v-cloak v-if="isService" class="col-form-label w-100 mt-2">
                            Text Top
                            <textarea class="form-control" rows="5"
                                      v-model="activePlugin.configurationDatabase.textTop"></textarea>
                            <span class="form-text lh-sm d-block">
                                Text above the list of accounts. Supports
                                <a href="#" data-bs-toggle="modal"
                                   data-bs-target="#markdownHelpModal">Markdown</a>.
                            </span>
                        </label>
                        <label v-cloak v-if="isService" class="col-form-label w-100">
                            Text Account
                            <textarea class="form-control" rows="5"
                                      v-model="activePlugin.configurationDatabase.textAccount"></textarea>
                            <span class="form-text lh-sm d-block">
                                Text below the account table. Supports
                                <a href="#" data-bs-toggle="modal"
                                   data-bs-target="#markdownHelpModal">Markdown</a>.
                            </span>
                        </label>
                        <label v-cloak v-if="isService" class="col-form-label w-100">
                            Text Register
                            <textarea class="form-control" rows="5"
                                      v-model="activePlugin.configurationDatabase.textRegister"></textarea>
                            <span class="form-text lh-sm d-block">
                                Text below the registration form/button. Supports
                                <a href="#" data-bs-toggle="modal"
                                   data-bs-target="#markdownHelpModal">Markdown</a>.
                            </span>
                        </label>
                        <label v-cloak v-if="isService" class="col-form-label w-100">
                            Text Pending
                            <textarea class="form-control" rows="5"
                                      v-model="activePlugin.configurationDatabase.textPending"></textarea>
                            <span class="form-text lh-sm d-block">
                                Text below an account with status "pending". Supports
                                <a href="#" data-bs-toggle="modal"
                                   data-bs-target="#markdownHelpModal">Markdown</a>.
                            </span>
                        </label>
                        <label class="col-form-label w-100">
                            Configuration Data
                            <textarea class="form-control" rows="15"
                                      v-model="activePlugin.configurationDatabase.configurationData"></textarea>
                            <span class="form-text lh-sm d-block">Additional configuration for the plugin.</span>
                        </label>
                    </fieldset>

                    <button class="mt-3 btn btn-success" :disabled="!formEnabled"
                            v-on:click.prevent="saveConfiguration">Save</button>
                    <span v-if="!formEnabled" class="small align-bottom"> Choose a plugin first</span>
                    <span class="form-text text-warning lh-sm d-block mt-1">
                        If you have changed the plugin in the drop down menu above, make sure that this
                        did not remove any configuration values that you still need.
                    </span>
                </div> <!-- card-body -->
            </div> <!-- card -->
        </div> <!-- col -->
    </div>
</div>
</template>

<script>
import {toRef} from "vue";
import Multiselect from '@suadelabs/vue3-multiselect';
import {apis, callApi} from "../../classes/NeucoreApi";
import Helper from "../../classes/Helper";
import Util from "../../classes/Util";
import Edit from '../../components/EntityEdit.vue';
import MarkdownHelpModal from '../../components/MarkdownHelpModal.vue';
import Data from "../../classes/Data";

export default {
    components: {
        Edit,
        MarkdownHelpModal,
        Multiselect,
    },

    props: {
        route: Array,
    },

    inject: ['store'],

    data() {
        return {
            h: new Helper(this),
            U: Util,
            settings: toRef(this.store.state, 'settings'),
            plugins: [],
            allGroups: null,
            configurations: null,
            activePlugin: null,
            isService: null,
            requiredGroups: '',
            URLs: [],
        }
    },

    computed: {
        formEnabled() {
            return (
                this.activePlugin.configurationDatabase.directoryName &&
                this.activePlugin.configurationDatabase.directoryName.length > 0
            );
        },

        pluginUrl() {
            return `${Data.envVars.backendHost}/plugin/${this.route[1]}/anything-here`;
        }
    },

    mounted() {
        window.scrollTo(0, 0);
        getList(this);
        getGroups(this, () => getPlugin(this));
        getConfigurations(this, () => getPlugin(this));
    },

    watch: {
        route() {
            getPlugin(this);
        },
    },

    methods: {
        async create(name) {
            return callApi(apis.pluginAdmin.pluginAdminCreate.bind(apis.pluginAdmin), {name: name})
                .then(data => {
                    this.emitter.emit('settingsChange');
                    this.$refs.editModal.hideModal();
                    this.h.message('Plugin created.', 'success');
                    window.location.hash = `#PluginAdmin/${data.id}`;
                    getList(this);
                })
                .catch(error => {
                    if (error.status === 400) {
                        this.h.message('Missing name.', 'error');
                    } else {
                        this.h.message('Error creating plugin.', 'error');
                    }
                });
        },

        async deleteIt(id) {
            return callApi(apis.pluginAdmin.pluginAdminDelete.bind(apis.pluginAdmin), {id: id})
                .then(() => {
                    this.emitter.emit('settingsChange');
                    this.$refs.editModal.hideModal();
                    this.h.message('Plugin deleted.', 'success');
                    window.location.hash = '#PluginAdmin';
                    getList(this);
                })
                .catch(() => {
                    this.h.message('Error deleting plugin', 'error');
                });
        },

        async rename(id, name) {
            return callApi(apis.pluginAdmin.pluginAdminRename.bind(apis.pluginAdmin), {id: id, name: name})
                .then(() => {
                    this.emitter.emit('settingsChange');
                    this.$refs.editModal.hideModal();
                    this.h.message('Plugin renamed.', 'success');
                    getList(this);
                    getPlugin(this);
                })
                .catch(error => {
                    if (error.status === 400) {
                        this.h.message('Missing name.', 'error');
                    } else {
                        this.h.message('Error renaming plugin.', 'error');
                    }
                });
        },

        updateConfiguration() {
            if (this.activePlugin.configurationDatabase.directoryName === '') {
                this.activePlugin.configurationDatabase.URLs = [];
                this.activePlugin.configurationDatabase.textTop = '';
                this.activePlugin.configurationDatabase.textAccount = '';
                this.activePlugin.configurationDatabase.textRegister = '';
                this.activePlugin.configurationDatabase.textPending = '';
                this.activePlugin.configurationDatabase.configurationData = '';
                this.URLs = [];
                this.activePlugin.configurationFile.types = [];

                return;
            }

            for (const config of this.configurations) {
                if (config.directoryName !== this.activePlugin.configurationDatabase.directoryName) {
                    continue;
                }

                this.activePlugin.configurationDatabase.URLs = config.URLs;
                this.activePlugin.configurationDatabase.textTop = config.textTop;
                this.activePlugin.configurationDatabase.textAccount = config.textAccount;
                this.activePlugin.configurationDatabase.textRegister = config.textRegister;
                this.activePlugin.configurationDatabase.textPending = config.textPending;
                this.activePlugin.configurationDatabase.configurationData = config.configurationData;
                this.URLs = this.activePlugin.configurationDatabase.URLs;

                this.activePlugin.configurationFile.types = config.types;
                this.isService = this.activePlugin.configurationFile.types.indexOf('service') !== -1

                return;
            }
        },

        async saveConfiguration() {
            const config = this.activePlugin.configurationDatabase;
            config.URLs = this.URLs.filter(url => url.url || url.title || url.target);
            config.requiredGroups = Util.buildIdList(this.requiredGroups);
            return callApi(
                apis.pluginAdmin.pluginAdminSaveConfiguration.bind(apis.pluginAdmin),
                {id: this.activePlugin.id, pluginConfigurationDatabase: config}
            )
                .then(() => {
                    this.emitter.emit('settingsChange');
                    this.$refs.editModal.hideModal();
                    this.h.message('Configuration updated.', 'success');
                    getList(this);
                    getPlugin(this);
                })
                .catch(error => {
                    if (error.status === 400) {
                        this.h.message('Invalid configuration data.', 'error');
                    } else {
                        this.h.message('Error updating configuration.', 'error');
                    }
                });
        },

        addUrl() {
            this.URLs.push({ url: '', title: '', target: '' });
        },

        showCreateModal() {
            this.$refs.editModal.showCreateModal();
        },

        showEditModal() {
            this.$refs.editModal.showEditModal(this.activePlugin);
        },

        showDeleteModal() {
            this.$refs.editModal.showDeleteModal(this.activePlugin);
        },
    }
}

function getList(vm) {
    callApi(apis.pluginAdmin.pluginAdminList.bind(apis.pluginAdmin))
        .then(data => {
            vm.plugins = data;
        })
        .catch(() => {
        });
}

function getGroups(vm, callback) {
    callApi(apis.group.userGroupAll.bind(apis.group))
        .then(data => {
            vm.allGroups = data;
            callback();
        })
        .catch(() => { // 403 usually
        });
}

function getConfigurations(vm, callback) {
    callApi(apis.pluginAdmin.pluginAdminConfigurations.bind(apis.pluginAdmin))
        .then(data => {
            vm.configurations = data;
            callback();
        })
        .catch(() => { // 403 usually
        });
}

function getPlugin(vm) {
    if (vm.allGroups === null || vm.configurations === null) {
        return; // wait for both
    }

    vm.activePlugin = null;
    vm.requiredGroups = '';
    vm.URLs = [];

    if (!vm.route[1] || !vm.h.hasRole('plugin-admin')) { // configuration object is incomplete without this role
        return;
    }

    callApi(apis.pluginAdmin.pluginAdminGet.bind(apis.pluginAdmin), {id: vm.route[1]})
        .then(data => {
            vm.activePlugin = data;
            if (vm.activePlugin.configurationFile) {
                vm.isService = vm.activePlugin.configurationFile.types.indexOf('service') !== -1
            } else {
                vm.activePlugin.configurationFile = {};

                // Set "isService" to true to show all input fields, so values already stored in the database are
                // visible. This is needed when updating old services from before there was a plugin.yml file.
                vm.isService = true;
            }
            if (vm.activePlugin.configurationDatabase) {
                vm.requiredGroups = findSelectedGroups(vm, vm.activePlugin.configurationDatabase.requiredGroups);
                vm.URLs = vm.activePlugin.configurationDatabase.URLs;
            } else {
                vm.activePlugin.configurationDatabase = {};
            }
        })
        .catch(() => {
        });
}

/**
 * @param vm
 * @param {array} selectedIds
 * @return {array}
 */
function findSelectedGroups(vm, selectedIds) {
    const groups = [];
    for (const group of vm.allGroups) {
        if (selectedIds && selectedIds.indexOf(group.id) !== -1) {
            groups.push(group);
        }
    }
    return groups;
}
</script>

<style scoped>
    .add-plugin {
        float: right;
        cursor: pointer;
    }
</style>
