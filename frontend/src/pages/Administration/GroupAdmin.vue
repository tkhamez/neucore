<template>
<div class="container-fluid">

    <edit :type="'Group'" ref="editModal"
          :functionCreate="create"
          :functionDelete="deleteIt"
          :functionRename="rename"
          v-on:groupChange="reloadGroups"></edit>

    <add-entity ref="addEntityModal" v-on:success="addAlliCorpSuccess()"></add-entity>

    <div class="row mb-3 mt-3">
        <div class="col-lg-12">
            <h1>Group Administration</h1>
        </div>
    </div>

    <div class="row">
        <div class="col-lg-4 sticky-column">
            <div class="nc-menu card border-secondary mb-3">
                <h4 class="card-header">
                    Groups
                    <button type="button" class="nc-icon-btn far fa-plus-square add-group" title="Add group"
                            @click="showCreateGroupModal()"></button>
                </h4>
                <div class="list-group">
                    <span v-for="group in groups" :key="group.id" class="nc-list-item-wrap" :class="{ active: groupId === group.id }">
                        <a class="list-group-item list-group-item-action"
                           :class="{ active: groupId === group.id }"
                           :href="`#GroupAdmin/${group.id}/${contentType}`">
                            {{ group.name }}
                            <span class="entity-info small">
                                {{ group.visibility }}
                                {{ group.autoAccept ? 'auto-accept' : '' }}
                                {{ group.isDefault ? 'default' : '' }}
                            </span>
                        </a>
                        <span class="entity-actions">
                            <button type="button" aria-label="Edit" title="Edit"
                                    class="nc-icon-btn warning fa-regular fa-pen-to-square me-1"
                                    @click="showEditGroupModal(group)"></button>
                            <button type="button" aria-label="Delete" title="Delete"
                                    class="nc-icon-btn danger far fa-trash-alt me-1"
                                    @click="showDeleteGroupModal(group)"></button>
                        </span>
                    </span>
                </div>
            </div>
        </div>
        <div v-cloak v-if="groupId" class="col-lg-8">
            <div class="card border-secondary mb-3" >
                <div class="card-header">
                    <h4>{{groupName}}</h4>
                    <label class="form-label" for="groupDescription">Description</label>
                    <textarea maxlength="1024" v-model="groupDescription" class="form-control"
                              v-on:input="changeDescriptionDelayed($event.target.value)"
                              id="groupDescription" rows="2"></textarea>
                </div>
            </div>
            <ul class="nc-nav nav nav-pills nav-fill">
                <li class="nav-item">
                    <a class="nav-link"
                       :class="{ 'active': contentType === 'managers' }"
                       :href="`#GroupAdmin/${groupId}/managers`">Managers</a>
                </li>
                <li class="nav-item">
                    <a class="nav-link"
                       :class="{ 'active': contentType === 'alliances' }"
                       :href="`#GroupAdmin/${groupId}/alliances`">
                        Alliances
                        <button type="button" class="nc-icon-btn far fa-plus-square add-alli-corp"
                                @mouseover="U.addHighlight" @mouseleave="U.removeHighlight"
                                @keydown.enter.prevent="showAddAlliCorpModal('Alliance')"
                                @keydown.space.prevent="showAddAlliCorpModal('Alliance')"
                                @click="showAddAlliCorpModal('Alliance')"
                                title="Add alliance"></button>
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link"
                       :class="{ 'active': contentType === 'corporations' }"
                       :href="`#GroupAdmin/${groupId}/corporations`">
                        Corporations
                        <button type="button" class="nc-icon-btn far fa-plus-square add-alli-corp"
                                @mouseover="U.addHighlight" @mouseleave="U.removeHighlight"
                                @keydown.enter.prevent="showAddAlliCorpModal('Corporation')"
                                @keydown.space.prevent="showAddAlliCorpModal('Corporation')"
                                @click="showAddAlliCorpModal('Corporation')"
                                title="Add corporation"></button>
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link"
                       :class="{ 'active': contentType === 'groups' }"
                       :href="`#GroupAdmin/${groupId}/groups`">Groups</a>
                </li>
                <li class="nav-item">
                    <a class="nav-link"
                       :class="{ 'active': contentType === 'members' }"
                       :href="`#GroupAdmin/${groupId}/members`">
                        Members
                        <span v-if="membersLoaded && contentType === 'members'">({{ members.length }})</span>
                    </a>
                </li>
            </ul>

            <admin v-cloak v-if="groupId && contentType !== 'members'" ref="admin"
                   :contentType="(contentType !== 'groups' ? contentType : 'requiredGroups')"
                   :typeId="groupId" :type="'Group'" :searchCurrentOnly="true"></admin>

            <admin v-cloak v-if="groupId && contentType === 'groups'" ref="admin"
                   :contentType="'forbiddenGroups'" :typeId="groupId"
                   :type="'Group'" :searchCurrentOnly="true"></admin>

            <div v-cloak v-if="contentType === 'members'" class="card border-secondary mb-3 table-responsive">
                <table class="table table-hover mb-0 nc-table-sm" aria-describedby="Members">
                    <thead>
                        <tr>
                            <th scope="col">ID</th>
                            <th scope="col">Name</th>
                            <th scope="col">Corporation</th>
                            <th scope="col">Alliance</th>
                            <th scope="col">Characters</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="member in members" :key="member.id">
                            <td>{{ member.id }}</td>
                            <td>{{ member.name }}</td>
                            <td>{{ member.corporationName }}</td>
                            <td>{{ member.allianceName }}</td>
                            <td>
                                <button class="btn btn-info btn-sm" v-on:click="h.showCharacters(member.id)">
                                    Show characters
                                </button>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

        </div>
    </div>
</div>
</template>

<script>
import {debounce} from "../../classes/Debounce";
import {apis, callApi} from "../../classes/NeucoreApi";
import Helper from "../../classes/Helper";
import Util from "../../classes/Util";
import AddEntity  from '../../components/EntityAdd.vue';
import Edit       from '../../components/EntityEdit.vue';
import Admin      from '../../components/EntityRelationEdit.vue';

export default {
    components: {
        AddEntity,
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
            groups: [],
            groupId: null, // current group
            groupName: '',
            groupDescription: '',
            contentType: '',
            members: [],
            membersLoaded: false,
        }
    },

    mounted() {
        window.scrollTo(0,0);
        getGroups(this);
        setGroupIdAndContentType(this);
    },

    watch: {
        route() {
            setGroupIdAndContentType(this);
            getGroups(this); // TODO need API endpoint to load one group only
        },
    },

    methods: {
        showCreateGroupModal() {
            this.$refs.editModal.showCreateModal();
        },

        showDeleteGroupModal(group) {
            this.$refs.editModal.showDeleteModal(group);
        },

        showEditGroupModal(group) {
            this.$refs.editModal.showEditModal(group);
        },

        showAddAlliCorpModal(addType) {
            this.$refs.addEntityModal.showModal(addType);
        },

        addAlliCorpSuccess() {
            if (this.$refs.admin) {
                this.$refs.admin.getSelectContent();
            }
        },

        async create(name) {
            return callApi(apis.group.userGroupCreate.bind(apis.group), {name: name})
                .then(data => {
                    this.$refs.editModal.hideModal();
                    this.h.message('Group created.', 'success');
                    window.location.hash = `#GroupAdmin/${data.id}`;
                    getGroups(this);
                })
                .catch(error => {
                    if (error.status === 409) {
                        this.h.message('A group with this name already exists.', 'error');
                    } else if (error.status === 400) {
                        this.h.message('Invalid name.', 'error');
                    } else {
                        this.h.message('Error creating group.', 'error');
                    }
                });
        },

        async deleteIt(id) {
            return callApi(apis.group.userGroupDelete.bind(apis.group), {id: id})
                .then(() => {
                    this.$refs.editModal.hideModal();
                    this.h.message('Group deleted.', 'success');
                    window.location.hash = '#GroupAdmin';
                    this.groupId = null;
                    this.contentType = '';
                    this.groupDescription = '';
                    getGroups(this);
                    this.emitter.emit('playerChange'); // current player could have been a manager or member
                })
                .catch(() => {
                    this.h.message('Error deleting group', 'error');
                });
        },

        async rename(id, name) {
            return callApi(apis.group.userGroupRename.bind(apis.group), {id: id, name: name})
                .then(() => {
                    this.h.message('Group renamed.', 'success');
                    this.$refs.editModal.hideModal();
                    this.emitter.emit('playerChange');
                    getGroups(this);
                })
                .catch(error => {
                    if (error.status === 409) {
                        this.h.message('A group with this name already exists.', 'error');
                    } else if (error.status === 400) {
                        this.h.message('Invalid group name.', 'error');
                    } else {
                        this.h.message('Error renaming group.', 'error');
                    }
                });
        },

        reloadGroups() {
            getGroups(this);
        },

        changeDescriptionDelayed(value) {
            changeDescriptionDebounced(this, value);
        },
    },
}

const changeDescriptionDebounced = debounce((vm, value) => {
    callApi(apis.group.userGroupUpdateDescription.bind(apis.group), {id: vm.groupId, description: value})
        .catch(error => {
            if (error.status === 403) {
                vm.h.message('Unauthorized.', 'error');
            }
        });
}, 250);

function setGroupIdAndContentType(vm) {
    vm.groupId = vm.route[1] ? Number.parseInt(vm.route[1], 10) : null;
    if (vm.groupId) {
        setActiveGroupData(vm);
        vm.contentType = vm.route[2] ? vm.route[2] : 'managers';
    }
    if (vm.contentType === 'members') {
        fetchMembers(vm);
    }
}

function getGroups(vm) {
    callApi(apis.group.userGroupAll.bind(apis.group))
        .then(data => {
            vm.groups = data;
            setActiveGroupData(vm);
        })
        .catch(() => { // 403 usually
        });
}

function setActiveGroupData(vm) {
    const activeGroup = vm.groups.filter(group => group.id === vm.groupId);
    if (activeGroup.length === 1) { // not yet there on page refresh
        vm.groupName = activeGroup[0].name;
        vm.groupDescription = activeGroup[0].description;
    }
}

function fetchMembers(vm) {
    vm.members = [];
    vm.membersLoaded = false;
    callApi(apis.group.userGroupMembers.bind(apis.group), {id: vm.groupId})
        .then(data => {
            vm.members = data;
            vm.membersLoaded = true;
        })
        .catch(() => {
        });
}
</script>

<style scoped>
    .add-group {
        float: right;
    }
    .add-alli-corp {
        position: relative;
        top: 1px;
        margin-left: 12px;
        font-size: 1.1rem;
    }
</style>
