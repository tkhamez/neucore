<!--suppress HtmlUnknownAnchorTarget -->
<template>
<div v-cloak v-if="authChar" class="modal" id="setupPasswordLoginModal" aria-labelledby="setupPasswordLoginModalTitle">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="setupPasswordLoginModalTitle">Setup password login</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <p>
                    You can use a password together with your account ID
                    <code>{{ player.id }}</code> to log in instead of using EVE SSO.
                </p>
                <div v-if="hasPassword" class="alert alert-info mb-0">
                    You already have a password. Generating a new password will replace the existing one.
                </div>
                <div v-else-if="player.id" class="alert alert-secondary mb-0">
                    You do not have a password yet.
                </div>
                <div v-if="newPassword" class="alert alert-success mt-3">
                    New password:
                    <code>{{ newPassword }}</code><br>
                    <small>Make a note of the password, it will not be displayed again!</small>
                </div>
                <div v-if="passwordError" class="alert alert-warning mt-3">
                    {{ passwordError }}
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                <button type="button" class="btn btn-primary"
                        v-on:click.prevent="generatePassword()"
                        :disabled="generatePasswordButtonDisabled">
                    Generate password
                </button>
            </div>
        </div>
    </div>
</div>

<nav class="navbar navbar-expand-lg navbar-dark bg-primary sticky-top">
    <div class="container-fluid">
        <a class="navbar-brand" :href="settings.customization_website">
            <img v-if="settings.customization_nav_logo" class="align-top me-2 align-middle" alt="Logo"
                 :src="settings.customization_nav_logo">
            {{ settings.customization_nav_title }}
        </a>
        <button class="navbar-toggler" type="button" data-bs-toggle="collapse"
                data-bs-target="#navbar01" aria-controls="navbar01"
                aria-expanded="true" aria-label="Toggle navigation">
            <span class="navbar-toggler-icon"></span>
        </button>
        <div class="navbar-collapse collapse" id="navbar01">
            <ul class="navbar-nav me-auto">
                <li v-if="h.hasRole('user')" class="nav-item">
                    <a class="nav-link" :class="{ active: page === 'Home' }" href="#Home">Home</a>
                </li>
                <li v-if="h.hasRole('user') && settings.navigationShowGroups === '1'" class="nav-item">
                    <a class="nav-link" :class="{ active: page === 'Groups' }" href="#Groups">Groups</a>
                </li>
                <li v-for="menu in getDropdownMenus()" :key="menu.id" class="nav-item dropdown">
                    <button type="button" class="nav-link dropdown-toggle"
                            :class="{ active: isActiveDropdown(menu.id) }"
                            data-bs-toggle="dropdown" aria-haspopup="true" aria-expanded="false">
                        {{ menu.name }}
                    </button>
                    <div class="dropdown-menu">
                        <a v-for="item in getNavigationItems(menu.id)" :key="item.href"
                           class="dropdown-item" :class="{ active: isActiveItem(item) }"
                           :href="item.href" :target="item.target">{{ item.name }}</a>
                    </div>
                </li>
                <li v-for="item in getNavigationItems(navigationParent.root.id)" :key="item.href" class="nav-item">
                    <a class="nav-link" :href="item.href" :target="item.target">{{ item.name }}</a>
                </li>
            </ul>

            <img v-if="authChar" :src="h.characterPortrait(authChar.id, 32)"
                 class="d-inline-block align-top me-2" alt="portrait">

            <div class="dropdown">
                <ul class="navbar-nav me-auto">
                    <li class="nav-item dropdown">
                        <button type="button" class="nav-link dropdown-toggle"
                                data-bs-toggle="dropdown" aria-haspopup="true" aria-expanded="false">
                            {{ authChar ? authChar.name : 'Not logged in' }}
                        </button>
                        <div class="dropdown-menu dropdown-menu-end">
                            <label class="dropdown-item form-switch">
                                <input class="form-check-input" type="checkbox" role="switch"
                                       :checked="isDark" :aria-checked="isDark" @change="toggleTheme">
                                <span class="ms-2">Dark Mode</span>
                            </label>
                            <button v-if="authChar" type="button" class="dropdown-item"
                                    @click="showPasswordLoginModal()">
                                <span role="img" class="fas fa-key"></span>
                                <span class="ms-2">Setup password login</span>
                            </button>
                            <button v-if="authChar" type="button" @click="logout()" class="dropdown-item">
                                <span role="img" class="fas fa-sign-out"></span>
                                Sign out
                            </button>
                        </div>
                    </li>
                </ul>
            </div>
        </div>
    </div>
</nav>
</template>

<script>
import {toRef} from "vue";
import {Collapse, Dropdown, Modal} from 'bootstrap';
import {apis, callApi} from '../classes/NeucoreApi';
import Data from '../classes/Data';
import Helper from "../classes/Helper";
import Util from "../classes/Util";

export default {
    inject: ['store'],

    props: {
        authChar: Object,
        route: Array,
        logout: Function,
    },

    data() {
        return {
            h: new Helper(this),
            player: toRef(this.store.state, 'player'),
            settings: toRef(this.store.state, 'settings'),
            navigationParent: {
                root:           { id: 'root',           name: '' },
                services:       { id: 'services',       name: 'Services' },
                management:     { id: 'management',     name: 'Management' },
                administration: { id: 'administration', name: 'Administration' },
                member_data:    { id: 'member_data',    name: 'Member Data' },
            },
            backendHost: Data.envVars.backendHost,
            navigationItems: {
                services: [],
                management: [
                    {path: 'GroupManagement', name: 'Groups', roles: ['group-manager']},
                    {path: 'AppManagement', name: 'Apps', roles: ['app-manager']},
                    {path: 'PlayerManagement', name: 'Player', roles: ['user-manager']},
                ],
                administration: [
                    {path: 'GroupAdmin', name: 'Groups', roles: ['group-admin']},
                    {path: 'AppAdmin', name: 'Apps', roles: ['app-admin']},
                    {path: 'UserAdmin', name: 'Users', roles: ['user-admin']},
                    {path: 'RoleAdmin', name: 'Roles', roles: ['user-admin']},
                    {path: 'PluginAdmin', name: 'Plugins', roles: ['plugin-admin']},
                    {path: 'TrackingAdmin', name: 'Tracking', roles: ['tracking-admin']},
                    {path: 'WatchlistAdmin', name: 'Watchlist', roles: ['watchlist-admin']},
                    {path: 'SystemSettings', name: 'Settings', roles: ['settings']},
                    {path: 'EVELoginAdmin', name: 'EVE Logins', roles: ['settings']},
                    {path: 'Statistics', name: 'Statistics', roles: ['statistics']},
                ],
                member_data: [
                    {path: 'Tracking', name: 'Member Tracking', roles: ['tracking']},
                    {path: 'Watchlist', name: 'Watchlist', roles: ['watchlist', 'watchlist-manager']},
                    {path: 'Characters', name: 'Characters', roles: ['user-chars']},
                    {path: 'Esi', name: 'ESI', roles: ['esi']},
                ],
            },
            page: '',
            isDark: false,
            setupPasswordLoginModal: null,
            newPassword: '',
            passwordError: '',
            generatePasswordButtonDisabled: false,
        }
    },

    computed: {
        hasPassword() {
            return this.player.hasPassword === true;
        },
    },

    mounted() {
        this.$nextTick(() => {
            window.setTimeout(addNavBehaviour, 500);
        });
        this.page = this.route[0];
        // Restore current theme
        this.isDark = document.documentElement.getAttribute('data-bs-theme') === 'dark';

        for (const serviceItem of this.settings.navigationServices) {
            this.navigationItems.services.push({
                path: `Service/${serviceItem.id}`,
                name: serviceItem.name,
                roles: ['user'],
            });
        }
    },

    watch: {
        route() {
            this.page = this.route[0];
        },
        isDark(newValue) {
            document.documentElement.setAttribute('data-bs-theme', newValue ? 'dark' : 'light');
        }
    },

    methods: {
        toggleTheme() {
            this.isDark = !this.isDark;
            localStorage.setItem('neucore-theme', this.isDark ? 'dark' : 'light');
        },

        getDropdownMenus() {
            return [
                this.navigationParent.services,
                this.navigationParent.management,
                this.navigationParent.administration,
                this.navigationParent.member_data,
            ].filter(menu => this.hasNavigationItem(menu.id));
        },

        hasNavigationItem(parent) {
            return this.getNavigationItems(parent).length > 0;
        },

        isActiveDropdown(menu) {
            if (!this.navigationItems[menu]) {
                return false;
            }
            for (const menuItem of this.navigationItems[menu]) {
                let check = this.page;
                if (menu === 'services') {
                    check += '/' + Number.parseInt(this.route[1], 10);
                }
                if (menuItem.path === check) {
                    return true;
                }
            }
            return false;
        },

        isActiveItem(item) {
            if (this.page === 'Service') {
                return `${this.page}/` + Number.parseInt(this.route[1], 10) === item.active;
            }
            return this.page === item.active;
        },

        getNavigationItems(parent) {
            let items = [];

            Object.entries(this.navigationItems)
                .filter(entry => entry[0] === parent)
                .forEach(entry => entry[1]
                    .filter(coreItem => this.h.hasAnyRole(coreItem.roles))
                    .forEach(coreItem => items.push({
                        active: coreItem.path,
                        href: `#${coreItem.path}`,
                        name: coreItem.name,
                        target: ''
                    }))
                );

            this.settings.navigationGeneralPlugins
                .filter(item => item.parent === parent)
                .forEach(pluginItem => items.push({
                    active: '',
                    href: this.backendHost + pluginItem.url,
                    name: pluginItem.name,
                    target: pluginItem.target,
                }))

            return items;
        },

        showPasswordLoginModal() {
            this.newPassword = '';
            this.passwordError = '';
            if (!this.setupPasswordLoginModal) {
                this.setupPasswordLoginModal = new Modal('#setupPasswordLoginModal');
            }
            this.setupPasswordLoginModal.show();
        },

        async generatePassword() {
            this.generatePasswordButtonDisabled = true;
            try {
                this.newPassword = await callApi(apis.auth.userAuthPasswordGenerate.bind(apis.auth));
                this.store.setPlayer({...this.player, hasPassword: true});
            } catch {
                this.passwordError = 'Error, please try again.';
            }
            this.generatePasswordButtonDisabled = false;
        },
    },
}

function addNavBehaviour() {
    const navMain = document.getElementById('navbar01');
    if (!navMain) {
        return;
    }
    const collapse = new Collapse('#navbar01', {toggle: false });

    // Close the un-collapsed navigation on click on a navigation item
    navMain.querySelectorAll('a:not([data-bs-toggle])').forEach(navItem => {
        navItem.addEventListener('click', () => {
            if (Util.isVisible('.navbar .navbar-toggler')) {
                collapse.hide();
            }
        });
    });

    // Open/close dropdown on mouse over/out.
    navMain.querySelectorAll('.dropdown').forEach(subNav => {
        ['mouseover', 'mouseout'].forEach(type => {
            subNav.addEventListener(type, evt => {
                if (Util.isVisible('.navbar .navbar-toggler')) {
                    return;
                }
                // noinspection JSUnresolvedFunction
                const element = evt.currentTarget.querySelector('.dropdown-toggle');
                // Can't use toggle(), that gets it wrong sometimes.
                if (evt.type === 'mouseover') {
                    new Dropdown(element).show();
                } else {
                    new Dropdown(element).hide();
                    // sometimes needed for some reason to remove the "active" colour
                    document.activeElement.blur();
                }
            });
        });
    });
}
</script>

<!--suppress CssUnusedSymbol -->
<style scoped>
    .dropdown-menu {
        margin: 0;
    }
    .navbar-brand img {
        max-height: 100px;
    }
    button.nav-link {
        background: none;
        border: 0;
    }
    .form-switch {
        cursor: pointer;
        padding-left: 3.5rem;
        .form-check-input {
            cursor: pointer;
        }
    }
</style>
