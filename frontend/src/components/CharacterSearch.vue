<!--
Input element to search for characters
 -->

<template>
    <div class="input-group input-group-sm mb-1">
        <label class="input-group-text" for="characterSearchInput">
            Search {{ admin ? 'Character' : 'Player' }}
        </label>
        <input type="text" class="form-control" id="characterSearchInput" ref="searchInput"
               placeholder="Name (min. 3 characters)" title="Name (min. 3 characters)"
               v-model="searchTerm" v-on:click="findCharacter" v-on:input="findCharacter($event.target.value)">
        <button class="btn" type="button" v-on:click="findCharacter('')" title="Clear input">&times;</button>
    </div>
    <label v-cloak v-if="optionPlugin" class="mb-2">
        <input type="checkbox" v-model="plugin"> Include results from service plugins.
    </label>
</template>

<script>
import {debounce} from '../classes/Debounce';
import {apis, callApi} from '../classes/NeucoreApi';

export default {
    props: {
        admin: Boolean, // false = search only for mains, otherwise all characters
        optionPlugin: Boolean, // Include results from plugins or not. (needs admin = true)
        currentOnly: Boolean, // false = include renamed and moved characters or not (only for admin=true)
    },

    emits: ['result'],

    data() {
        return {
            searchTerm: '',
            plugin: false,
        }
    },

    watch: {
        plugin() {
            this.findCharacter(this.searchTerm)
        }
    },

    methods: {
        findCharacter(value) {
            if (typeof value === typeof '') {
                this.searchTerm = value;
            }

            if (this.searchTerm === '' || this.searchTerm.length < 3) {
                this.$emit('result', []);
                this.$refs.searchInput.focus();
            } else {
                findCharacter(this);
            }
        },
    },
}

const findCharacter = debounce(async vm => {
    let fn;
    let params;
    if (vm.admin) {
        fn = apis.character.findCharacter.bind(apis.character);
        params = {
            name: vm.searchTerm,
            currentOnly: vm.currentOnly ? 'true' : 'false',
            plugin: vm.plugin ? 'true' : 'false',
        };
    } else {
        fn = apis.character.findPlayer.bind(apis.character);
        params = {name: vm.searchTerm};
    }
    try {
        const data = await callApi(fn, params);
        vm.$emit('result', data);
    } catch { // 403 usually
        vm.$emit('result', []);
    }
}, 250);
</script>
