<!--
Modal window to add alliances or corporations to the database.
 -->

<template>
    <div v-cloak class="modal" id="addAlliCorpModal" tabindex="-1" aria-labelledby="addAlliCorpModalTitle">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="addAlliCorpModalTitle">Add {{ addType }} from ESI to local database</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <label class="form-label" for="entityAddSearch">Search {{ addType }}</label>
                    <multiselect v-model="searchSelected" :options="searchResults" id="entityAddSearch"
                                 :name="`Search ${addType}`"
                                 label="name" track-by="id"
                                 :placeholder="messages.typeToSearch1"
                                 :searchable="true"
                                 :loading="searchIsLoading"
                                 :internal-search="false"
                                 :max-height="600"
                                 :show-no-results="false"
                                 @search-change="searchAlliCorp">
                    </multiselect>
                    <small class="text-muted">Use exact name if there is no result.</small>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                </div>
            </div>
        </div>
    </div>
</template>

<script>
import {toRef} from "vue";
import {debounce} from "../classes/Debounce";
import {openModal} from "../classes/ModalHelper";
import Multiselect from 'vue-multiselect';
import {apis, callApi} from "../classes/NeucoreApi";
import Data from "../classes/Data";
import Helper from "../classes/Helper";

export default {
    components: {
        Multiselect,
    },

    inject: ['store'],

    data() {
        return {
            h: new Helper(this),
            settings: toRef(this.store.state, 'settings'),
            messages: Data.messages,
            addType: '', // alliance or corp
            searchIsLoading: false,
            searchResults: [],
            searchSelected: null,
            addAlliCorpModal: null,
        }
    },

    watch: {
        searchSelected() {
            void addAlliCorp(this);
        }
    },

    methods: {
        showModal(addType) {
            this.addType = addType;
            this.searchResults = [];
            this.searchSelected = null;
            this.addAlliCorpModal = openModal('#addAlliCorpModal');
        },

        searchAlliCorp(query) {
            if (query.length < 3) {
                return;
            }
            searchAlliCorpDelayed(this, query);
        },
    }
}

const searchAlliCorpDelayed = debounce((vm, query) => {
    let category;
    if (vm.addType === 'Corporation') {
        category = 'corporations';
    } else if (vm.addType === 'Alliance') {
        category = 'alliances';
    } else {
        return;
    }

    vm.searchIsLoading = true;
    vm.searchResults = [];
    vm.h.fetch(`${vm.settings.esiHost}/universe/ids`, {
        method: 'POST',
        headers: {
            'X-Compatibility-Date': vm.settings.esiCompatibilityDate
        },
        body: JSON.stringify([query])
    }).then(response => {
        vm.searchIsLoading = false;
        if (!response.ok) {
            throw new Error();
        }
        return response.json();
    }).then(data => {
        if (typeof data[category] !== typeof []) {
            return;
        }
        vm.searchResults = []; // reset again because of parallel request
        for (const result of data[category]) {
            vm.searchResults.push(result);
        }
    }).catch(() => {
        vm.searchIsLoading = false;
        vm.searchResults.push({ name: 'Error, please try again later.'});
    });
}, 250);

async function addAlliCorp(vm) {
    if (!vm.searchSelected) {
        return;
    }

    let fn;
    if (vm.addType === 'Corporation') {
        fn = apis.corporation.userCorporationAdd.bind(apis.corporation);
    } else if (vm.addType === 'Alliance') {
        fn = apis.alliance.add.bind(apis.alliance);
    } else {
        return;
    }

    try {
        const data = await callApi(fn, {id: vm.searchSelected.id});
        vm.addAlliCorpModal.hide();
        vm.h.message(`${vm.addType} "[${data.ticker}] ${data.name}" added.`, 'success');
        vm.$emit('success');
    } catch (error) {
        if (error.status === 409) {
            vm.h.message(`${vm.addType} already exist.`, 'warning');
        } else if (error.status === 404) {
            vm.h.message(`${vm.addType} not found.`, 'error');
        } else {
            vm.h.message(`Error adding ${vm.addType}.`, 'error');
        }
    }
}
</script>
