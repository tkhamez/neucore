<template>
<div class="container-fluid">

    <edit :type="'Watchlist'" ref="editModal"
          :functionCreate="create"
          :functionDelete="deleteIt"
          :functionRename="rename"></edit>

    <div class="row mb-3 mt-3">
        <div class="col-lg-12">
            <h1>Watchlist Administration</h1>
        </div>
    </div>

    <div class="row">
        <div class="col-lg-4 sticky-column">
            <div class="nc-menu card border-secondary mb-3">
                <h4 class="card-header">
                    Watchlists
                    <span class="far fa-plus-square add-watchlist" title="Add watchlist"
                          @mouseover="U.addHighlight" @mouseleave="U.removeHighlight"
                          v-on:click="showCreateWatchlistModal()"></span>
                </h4>
                <div class="list-group">
                    <span v-for="watchlist in watchlists" :key="watchlist.id" class="nc-list-item-wrap"
                          :class="{ active: currentWatchlist && currentWatchlist.id === watchlist.id }">
                        <a class="list-group-item list-group-item-action"
                           :class="{ active: currentWatchlist && currentWatchlist.id === watchlist.id }"
                           :href="`#WatchlistAdmin/${watchlist.id}/${contentType}`">{{ watchlist.name }}
                        </a>
                        <span class="entity-actions">
                            <span role="img" aria-label="Edit" title="Edit"
                                  class="fa-regular fa-pen-to-square me-1"
                                  @mouseover="(ele) => U.addHighlight(ele, 'warning')"
                                  @mouseleave="(ele) => U.removeHighlight(ele, 'warning')"
                                  v-on:click="showEditWatchlistModal(watchlist)"></span>
                            <span role="img" aria-label="Delete" title="Delete"
                                  class="far fa-trash-alt me-1"
                                  @mouseover="(ele) => U.addHighlight(ele, 'danger')"
                                  @mouseleave="(ele) => U.removeHighlight(ele, 'danger')"
                                  v-on:click="showDeleteWatchlistModal(watchlist)"></span>
                        </span>
                    </span>
                </div>
            </div>
        </div>
        <div class="col-lg-8">
            <div class="card border-secondary mb-3" >
                <h4 class="card-header">{{ currentWatchlist ? currentWatchlist.name : '' }}</h4>
            </div>
            <ul v-cloak v-if="currentWatchlist" class="nc-nav nav nav-pills nav-fill">
                <li class="nav-item">
                    <a class="nav-link"
                       :class="{ 'active': contentType === 'groups' }"
                       :href="`#WatchlistAdmin/${currentWatchlist.id}/groups`">View</a>
                </li>
                <li class="nav-item">
                    <a class="nav-link"
                       :class="{ 'active': contentType === 'groupsManage' }"
                       :href="`#WatchlistAdmin/${currentWatchlist.id}/groupsManage`">Manage</a>
                </li>
                <li class="nav-item">
                    <a class="nav-link"
                       :class="{ 'active': contentType === 'setting' }"
                       :href="`#WatchlistAdmin/${currentWatchlist.id}/setting`">Settings</a>
                </li>
            </ul>

            <admin v-cloak v-if="currentWatchlist && ['groups', 'groupsManage'].indexOf(contentType) !== -1"
                   :contentType="contentType" :type="'Watchlist'" :typeId="currentWatchlist.id"></admin>

            <div v-cloak v-if="currentWatchlist && contentType === 'setting'" class="card border-secondary mb-3">
                <div class="card-body mb-0">
                    <div class="form-check">
                        <label class="form-check-label" for="lockWatchlistSettings">
                            <strong>Lock Watchlist settings.</strong>
                        </label>
                        <input class="form-check-input" type="checkbox" value="1"
                               id="lockWatchlistSettings" name="lockWatchlistSettings"
                               :checked="currentWatchlist.lockWatchlistSettings === true"
                               @change="saveLockWatchlistSettings($event.target.checked)">
                        <p class="mb-0">
                            If checked, only watchlist admins can add or remove corporations and alliances from
                            the watchlist. This has no effect on the kick and allow list settings.
                        </p>
                    </div>
                </div>
            </div>
            <div v-cloak v-if="currentWatchlist && contentType === 'setting' && currentWatchlist.lockWatchlistSettings"
                 class="card border-secondary">
                <div class="card-header">Alliances and Corporations to watch</div>
                <div class="card-body mb-0">
                    <admin :contentType="'alliances'" :type="'Watchlist'" :typeId="currentWatchlist.id"></admin>
                    <admin :contentType="'corporations'" :type="'Watchlist'" :typeId="currentWatchlist.id"></admin>
                </div>
            </div>
        </div>
    </div>
</div>
</template>

<script>
import {apis, callApi} from "../../classes/NeucoreApi";
import Admin from '../../components/EntityRelationEdit.vue';
import Edit from '../../components/EntityEdit.vue';
import Helper from "../../classes/Helper";
import Util from "../../classes/Util";

export default {
    components: {
        Admin,
        Edit,
    },

    props: {
        route: Array,
    },

    data() {
        return {
            h: new Helper(this),
            U: Util,
            watchlists: [],
            currentWatchlist: null,
            contentType: '',
        }
    },

    mounted() {
        window.scrollTo(0,0);
        getWatchlists(this);
    },

    watch: {
        route() {
            setWatchlistAndContentType(this);
        },
    },

    methods: {
        showCreateWatchlistModal() {
            this.$refs.editModal.showCreateModal();
        },

        showDeleteWatchlistModal(watchlist) {
            this.$refs.editModal.showDeleteModal(watchlist);
        },

        showEditWatchlistModal(watchlist) {
            this.$refs.editModal.showEditModal(watchlist);
        },

        async create(newName) {
            return callApi(apis.watchlist.watchlistCreate.bind(apis.watchlist), {name: newName})
                .then(data => {
                    this.$refs.editModal.hideModal();
                    this.h.message('Watchlist created.', 'success');
                    window.location.hash = `#WatchlistAdmin/${data.id}`;
                    getWatchlists(this);
                })
                .catch(error => {
                    if (error.status === 400) {
                        this.h.message('Missing name.', 'error');
                    } else {
                        this.h.message('Error creating watchlist.', 'error');
                    }
                });
        },

        async deleteIt(id) {
            try {
                await callApi(apis.watchlist.watchlistDelete.bind(apis.watchlist), {id: id});
                this.$refs.editModal.hideModal();
                this.h.message('Watchlist deleted.', 'success');
                window.location.hash = '#WatchlistAdmin';
                this.currentWatchlist = null;
                this.contentType = '';
                getWatchlists(this);
                this.emitter.emit('playerChange'); // current player could have been a manager or "viewer"
            } catch {
                this.h.message('Error deleting watchlist.', 'error');
            }
        },

        async rename(id, name) {
            return callApi(apis.watchlist.watchlistRename.bind(apis.watchlist), {id: id, name: name})
                .then(() => {
                    this.h.message('Watchlist renamed.', 'success');
                    this.$refs.editModal.hideModal();
                    getWatchlists(this);
                })
                .catch(error => {
                    if (error.status === 400) {
                        this.h.message('Missing name.', 'error');
                    } else {
                        this.h.message('Error renaming watchlist.', 'error');
                    }
                });
        },

        async saveLockWatchlistSettings(checked) {
            const lock = checked ? '1' : '0';
            return callApi(apis.watchlist.watchlistLockWatchlistSettings.bind(apis.watchlist),
                {id: this.currentWatchlist.id, lock: lock})
                .then(data => {
                    this.currentWatchlist = data;
                    for (let i = 0; i < this.watchlists.length; i++) {
                        if (this.watchlists[i].id === data.id) {
                            this.watchlists[i] = data;
                            break;
                        }
                    }
                })
                .catch(() => {
                    this.h.message('Error.', 'error');
                });
        },
    }
}

function setWatchlistAndContentType(vm) {
    const watchlistId = vm.route[1] ? Number.parseInt(vm.route[1], 10) : null;
    if (watchlistId) {
        vm.currentWatchlist = vm.watchlists.filter(watchlist => watchlist.id === watchlistId)[0];
        vm.contentType = vm.route[2] ? vm.route[2] : 'groups';
    }
}

function getWatchlists(vm) {
    callApi(apis.watchlist.watchlistListAll.bind(apis.watchlist))
        .then(data => {
            vm.watchlists = data;
            setWatchlistAndContentType(vm);
        })
        .catch(() => {
        });
}
</script>

<style scoped>
    .add-watchlist {
        float: right;
        cursor: pointer;
    }
</style>
