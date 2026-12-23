<template>
    <div class="container-fluid">

        <div v-cloak class="modal fade" id="leaveGroupModal" aria-labelledby="leaveGroupModalTitle">
            <div class="modal-dialog">
                <div v-cloak v-if="groupToLeave" class="modal-content">
                    <div class="modal-header">
                        <h5 class="modal-title" id="leaveGroupModalTitle">Leave Group</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        <p>
                            Are you sure you want to leave this group?
                            If you wish to rejoin later, you must reapply.
                        </p>
                        <p class="text-warning">{{ groupToLeave.name }}</p>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="button" class="btn btn-danger" data-bs-dismiss="modal" v-on:click="leave()">
                            LEAVE group
                        </button>
                    </div>
                </div>
            </div>
        </div>

        <div class="row mb-3 mt-3">
            <div class="col-lg-12">
                <h1 id="groups_table_requestable_groups">Requestable Groups</h1>
                <table class="table table-hover table-sm" aria-labelledby="groups_table_requestable_groups">
                    <thead>
                        <tr>
                            <th scope="col">Name</th>
                            <th scope="col">Description</th>
                            <th scope="col">Status</th>
                            <th scope="col">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-if="player && groups && applications" v-for="group in getGroupsWithStatus()" :key="group.id">
                            <td>{{ group.name }}</td>
                            <td style="white-space: pre-wrap;">{{ group.description }}</td>
                            <td>{{ group.statusText }}</td>
                            <td>
                                <template v-if="!group.isAutoManaged">
                                    <button v-if="group.statusText === 'Member'"
                                            type="button" class="btn btn-warning btn-sm"
                                            v-on:click="askLeave(group.id, group.name, group.autoAccept)">
                                        Leave group
                                    </button>
                                    <button v-if="group.statusText === ''"
                                            type="button" class="btn btn-primary btn-sm"
                                            v-on:click="apply(group.id)">
                                        {{ group.autoAccept ? 'Join' : 'Apply' }}
                                    </button>
                                    <button v-if="group.statusText === 'pending' || group.statusText === 'denied'"
                                            type="button" class="btn btn-secondary btn-sm"
                                            v-on:click="cancel(group.id)">
                                        {{ group.statusText === 'pending' ? 'Cancel' : 'Remove' }} application
                                    </button>
                                </template>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</template>

<script>
import {toRef} from "vue";
import {Modal} from "bootstrap";
import {apis, callApi} from '../classes/NeucoreApi';

export default {
    inject: ['store'],

    data() {
        return {
            player: toRef(this.store.state, 'player'),
            groups: null,
            applications: null,
            groupToLeave: null,
            leaveGroupModal: null,
        }
    },

    mounted() {
        window.scrollTo(0,0);
        this.emitter.emit('playerChange'); // Ensure group memberships are up-to-date.
        getPublicGroups(this);
        getApplications(this);
    },

    methods: {
        getGroupsWithStatus() {
            const groups = [];
            for (const group of this.groups) {
                group.statusText = getStatus(this, group.id);
                groups.push(group);
            }
            return groups;
        },

        async apply(groupId) {
            try {
                try {
                    return await callApi(apis.player.addApplication.bind(apis.player), {gid: groupId});
                } catch {
                }
            } finally {
                this.emitter.emit('playerChange');
                getApplications(this);
            }
        },

        async cancel(groupId) {
            try {
                try {
                    return await callApi(apis.player.removeApplication.bind(apis.player), {gid: groupId});
                } catch {
                }
            } finally {
                getApplications(this);
            }
        },

        askLeave(groupId, groupName, autoAccept) {
            this.groupToLeave = {
                id: groupId,
                name: groupName,
            };
            if (autoAccept) {
                this.leave();
            } else {
                this.leaveGroupModal = new Modal('#leaveGroupModal');
                this.leaveGroupModal.show();
            }
        },

        async leave() {
            const id = this.groupToLeave.id;
            if (this.leaveGroupModal) {
                this.leaveGroupModal.hide();
            }
            this.groupToLeave = null;
            try {
                try {
                    return await callApi(apis.player.leaveGroup.bind(apis.player), {gid: id});
                } catch {
                }
            } finally {
                this.emitter.emit('playerChange');
                getApplications(this);
            }
        }
    }
}

function getPublicGroups(vm) {
    callApi(apis.group.userGroupPublic.bind(apis.group))
        .then(data => {
            vm.groups = data;
        })
        .catch(() => { // 403 usually
            vm.groups = null;
        });
}

function getApplications(vm) {
    callApi(apis.player.showApplications.bind(apis.player))
        .then(data => {
            vm.applications = data;
        })
        .catch(() => { // 403 usually
            vm.applications = null;
        });
}

function getStatus (vm, groupId) {
    for (const member of vm.player.groups) {
        if (member.id === groupId) {
            return 'Member';
        }
    }
    for (const application of vm.applications) {
        if (application.group.id === groupId) {
            return application.status;
        }
    }
    return ''; // not a member, no application
}
</script>
