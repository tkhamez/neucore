<!--
Modal windows to create, delete and edit entities
-->

<template>
<div>
    <div v-cloak class="modal" id="createModal" aria-labelledby="createModalTitle">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="createModalTitle">Create {{ type }}</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <label class="form-label" for="entityEditCreateName">{{ type }} name</label>
                    <input class="form-control" v-model="newName" type="text" id="entityEditCreateName">
                    <span v-if="['Group', 'EveLogin'].indexOf(type) !== -1" class="form-text">
                        {{ Data.messages.itemNameAllowedCharsHelp }}<br>
                        Maximum length: {{ type === 'EveLogin' ? '20' : '64' }}
                        <span v-if="type === 'EveLogin'">
                            <br>
                            Names starting with '{{ Data.loginPrefixProtected }}' are reserved for internal use.
                        </span>
                    </span>
                    <span v-if="type === 'Watchlist'" class="form-text">Maximum length: 32</span>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary" v-on:click="functionCreate(newName)">Create</button>
                </div>
            </div>
        </div>
    </div>

    <div class="modal" id="deleteModal" aria-labelledby="deleteModalTitle">
        <div class="modal-dialog">
            <div v-cloak v-if="item" class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="deleteModalTitle">Delete {{ type }}</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <p>Are you sure you want to <strong>permanently</strong> delete this {{ type }}?</p>
                    <p class="text-warning">{{ item.name ? item.name : item.id }}</p>
                    <p v-cloak v-if="type === 'EveLogin'">
                        <span role="img" class="fas fa-exclamation-triangle text-warning"></span>
                        This will also delete <strong>all</strong> associated existing tokens from any character!
                    </p>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="button" class="btn btn-danger" v-on:click="functionDelete(item.id)">
                        DELETE {{ type }}
                    </button>
                </div>
            </div>
        </div>
    </div>

    <div class="modal" id="editModal" aria-labelledby="editModalTitle">
        <div class="modal-dialog">
            <div v-cloak v-if="item" class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="editModalTitle">Edit {{ type }}</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <label class="form-label" for="entityEditEditName">{{ type }} name</label>
                    <input v-model="item.name" class="form-control" type="text" id="entityEditEditName">
                    <span v-if="type === 'Watchlist'" class="form-text">Maximum length: 32</span>
                    <span v-if="type === 'Group'" class="form-text">
                        {{ Data.messages.itemNameAllowedCharsHelp }}<br>
                        Maximum length: 64
                    </span>
                    <p v-cloak v-if="type === 'Group'" class="text-warning">
                        Please note that renaming a group may break apps that rely on the name instead of the ID.
                    </p>
                    <button v-cloak v-if="type === 'Group'" type="button" class="btn btn-warning"
                            v-on:click="functionRename(item.id, item.name)">
                        Rename {{ type }}
                    </button>

                    <hr v-cloak v-if="type === 'Group'">
                    <div v-cloak v-if="type === 'Group'">
                        <label class="form-label" for="entityEditVisibility">Group visibility</label>
                        <select class="form-select" id="entityEditVisibility"
                                v-model="groupVisibility" v-on:change="setVisibility()">
                            <option value="private">private</option>
                            <option value="public">public</option>
                        </select>
                    </div>
                    <div v-cloak v-if="type === 'Group'" class="form-check mt-3">
                        <label class="form-check-label" for="entityEditAutoAccept">
                            Automatically accept applications
                        </label>
                        <input class="form-check-input" type="checkbox" id="entityEditAutoAccept"
                               v-model="groupAutoAccept" v-on:change="toggleGroupCheckbox('auto-accept')">
                    </div>
                    <div v-cloak v-if="type === 'Group'" class="form-check mt-2">
                        <label class="form-check-label" for="entityEditIsDefault">
                            Default (add to every account)
                        </label>
                        <input class="form-check-input" type="checkbox" id="entityEditIsDefault"
                               v-model="groupIsDefault" v-on:change="toggleGroupCheckbox('is-default')">
                    </div>

                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                    <button v-cloak v-if="type !== 'Group'" type="button" class="btn btn-warning"
                            v-on:click="functionRename(item.id, item.name)">
                        Rename {{ type }}
                    </button>
                </div>

            </div>
        </div>
    </div>
</div>
</template>

<script>
import {Modal} from 'bootstrap';
import {apis, callApi} from '../classes/NeucoreApi';
import Data from '../classes/Data';
import Helper from "../classes/Helper";

export default {
    props: {
        type: String,
        functionCreate: null,
        functionDelete: null,
        functionRename: null,
    },

    data() {
        return {
            Data: Data,
            h: new Helper(this),
            newName: '',
            groupVisibility: '',
            groupAutoAccept: '',
            groupIsDefault: '',
            item: null,
            createModal: null,
            deleteModal: null,
            editModal: null,
        }
    },

    methods: {
        showCreateModal() {
            this.newName = '';
            this.createModal = new Modal('#createModal');
            this.createModal.show();
        },

        /**
         * @param item the object to delete (must have id and name property)
         */
        showDeleteModal(item) {
            this.item = {
                id: item.id,
                name: item.name,
            };
            this.deleteModal = new Modal('#deleteModal');
            this.deleteModal.show();
        },

        showEditModal(item) {
            this.item = {
                id: item.id,
                name: item.name,
            };
            if (this.type === 'Group') {
                this.groupVisibility = item.visibility;
                this.groupAutoAccept = item.autoAccept;
                this.groupIsDefault = item.isDefault;
            }
            this.editModal = new Modal('#editModal');
            this.editModal.show();
        },

        hideModal() {
            if (this.createModal) {
                this.createModal.hide();
            }
            if (this.deleteModal) {
                this.deleteModal.hide();
            }
            if (this.editModal) {
                this.editModal.hide();
            }
        },

        async setVisibility() {
            try {
                await callApi(
                    apis.group.setVisibility.bind(apis.group),
                    {id: this.item.id, choice: this.groupVisibility}
                );
            } catch {
                this.h.message('Error saving visibility.', 'error');
                return;
            }
            this.h.message('Visibility saved.', 'success');
            this.emitter.emit('settingsChange'); // because of "navigationShowGroups"
            this.emitter.emit('playerChange');
            this.$emit('groupChange');
        },

        async toggleGroupCheckbox(name) {
            let fn;
            if (name === 'auto-accept') {
                fn = apis.group.userGroupSetAutoAccept.bind(apis.group);
            } else if (name === 'is-default') {
                fn = apis.group.userGroupSetIsDefault.bind(apis.group);
            }
            if (!fn) {
                return;
            }
            try {
                const value = name === 'auto-accept'
                    ? (this.groupAutoAccept ? 'on' : 'off')
                    : (this.groupIsDefault ? 'on' : 'off');
                await callApi(fn, {id: this.item.id, choice: value});
            } catch {
                this.h.message(`Error saving ${name}.`, 'error');
                return;
            }
            this.h.message(`${name} saved.`, 'success');
            this.$emit('groupChange');
        },
    },
}
</script>
