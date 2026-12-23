<template>
    <a href="#main-content" class="visually-hidden-focusable btn btn-primary btn-sm skip-link">Skip to main content</a>

    <div v-if="loadingCount > 0" v-cloak id="loader" role="status" aria-label="Loading"></div>

    <div v-if="messageTxt" v-cloak class="alert alert-dismissible fade show app-alert" :class="[messageType]"
         :role="messageType === 'alert-error' || messageType === 'alert-danger' ? 'alert' : 'status'">
        {{ messageTxt }}
        <button type="button" class="btn-close" v-on:click="messageTxt = ''" aria-label="Close"></button>
    </div>

    <nav-bar v-if="settingsLoaded" v-cloak :auth-char="authChar" :logout="logout" :route="route"></nav-bar>

    <playerModal ref="playerModal"></playerModal>
    <copy-text ref="copyText"></copy-text>

    <main id="main-content" tabindex="-1">
        <component v-if="settingsLoaded" v-cloak v-bind:is="page"
                   :route="route"
                   :auth-char="authChar"
                   :authLoaded="authLoaded"
        ></component>
    </main>

    <footer class="footer border-top text-muted small">
        <div class="container-fluid">
            <span v-cloak>{{ settings.customization_footer_text }}</span>
        </div>
        <div class="container-fluid small">
            <div class="second-row">
                EVE Online® and related materials are trademarks of
                <a class="external" href="https://fenriscreations.com/" target="_blank"
                   rel="noopener noreferrer">Fenris Creations</a>.
                <span class="brand">
                    <a :href="settings.repository" class="text-muted"
                       target="_blank" rel="noopener noreferrer" title="Neucore on GitHub">
                        <img :src="logo" alt=""> Neucore
                    </a>
                </span>
            </div>
        </div>
    </footer>
</template>

<script>
import {defineAsyncComponent, toRef} from "vue";
import {apis, backendHost, callApi, setCsrfToken, setHelper} from "./classes/NeucoreApi";
import Data   from "./classes/Data";
import Helper from "./classes/Helper";
import Util   from "./classes/Util";
import NavBar      from './components/NavBar.vue';
import PlayerModal from './components/PlayerModal.vue';
import CopyText    from './components/CopyText.vue';
import Home    from './pages/Home.vue';
import Groups  from './pages/Groups.vue';
import Service from './pages/Service.vue';
import logo from "../../setup/logo-small.svg";

const lazyPage = name => defineAsyncComponent(
    () => import('./pages/lazyPages.js').then(m => m[name])
);

export default {
    name: 'app',

    components: {
        // components
        NavBar,
        PlayerModal,
        CopyText,

        // Pages
        Home,
        Groups,
        Service,

        // Management
        GroupManagement: lazyPage('GroupManagement'),
        AppManagement: lazyPage('AppManagement'),
        PlayerManagement: lazyPage('PlayerManagement'),

        // Administration
        GroupAdmin: lazyPage('GroupAdmin'),
        AppAdmin: lazyPage('AppAdmin'),
        UserAdmin: lazyPage('UserAdmin'),
        RoleAdmin: lazyPage('RoleAdmin'),
        PluginAdmin: lazyPage('PluginAdmin'),
        TrackingAdmin: lazyPage('TrackingAdmin'),
        WatchlistAdmin: lazyPage('WatchlistAdmin'),
        SystemSettings: lazyPage('SystemSettings'),
        EVELoginAdmin: lazyPage('EVELoginAdmin'),
        Statistics: defineAsyncComponent(() => import('./pages/Administration/Statistics.vue')),

        // MemberData
        Tracking: defineAsyncComponent(() => import('./pages/MemberData/Tracking.vue')),
        Watchlist: lazyPage('Watchlist'),
        Characters: lazyPage('Characters'),
        Esi: lazyPage('Esi'),
    },

    inject: ['store'],

    data() {
        return {
            h: new Helper(this),
            logo: logo,

            loadingCount: toRef(this.store.state, 'loadingCount'),
            settings: toRef(this.store.state, 'settings'),
            player: toRef(this.store.state, 'player'),

            /**
             * Current route (hash split by /), first element is the current page.
             */
            route: [],

            loginRedirect: '',

            /**
             * All available pages
             */
            pages: [
                'Home',
                'Groups',
                'Service',
                'GroupManagement',
                'AppManagement',
                'PlayerManagement',
                'GroupAdmin',
                'AppAdmin',
                'PluginAdmin',
                'UserAdmin',
                'RoleAdmin',
                'TrackingAdmin',
                'WatchlistAdmin',
                'SystemSettings',
                'EVELoginAdmin',
                'Statistics',
                'Tracking',
                'Watchlist',
                'Characters',
                'Esi',
            ],

            /**
             * Current page
             */
            page: null,

            authLoaded: false,

            /**
             * The authenticated character
             */
            authChar: null,

            messageTxt: '',

            messageTimeout: null,

            messageType: '',

            settingsLoaded: false,
        }
    },

    created() {
        // environment variables (the backend host is resolved in NeucoreApi, which
        // configures the API client with it)
        Data.envVars = {
            baseUrl: import.meta.env.BASE_URL,
            eveImageServer: import.meta.env.VITE_EVE_IMAGE_SERVER,
            backendHost: backendHost,
        };

        // provide the app helper to the API client (global ajax loading indicator)
        setHelper(this.h);

        // Store redirect param from login
        this.loginRedirect = Util.getHashParameter('redirect', '');
        Util.removeHashParameter('redirect');

        // initial route
        this.updateRoute();

        // route listener
        window.addEventListener('hashchange', () => {
            this.updateRoute(true);
        });

        // event listener
        this.emitter.on('message', data => {
            this.showMessage(data.text, data.type, data.timeout);
        });
        this.emitter.on('copyText', characters => {
            this.$refs.copyText.exec(characters);
        });

        // refresh session every 5 minutes
        window.setInterval(() => {
            this.getAuthenticatedCharacter(true);
        }, 1000*60*5);

        // event listeners
        this.emitter.on('playerChange', () => {
            this.getPlayer();
            this.getSettings(); // roles and groups of a player can affect settings
        });
        this.emitter.on('settingsChange', () => {
            this.getSettings();
        });
        this.emitter.on('showCharacters', playerId => {
            this.$refs.playerModal.showCharacters(playerId);
        });

        // Get initial data.
        this.getSettings(_ => {
            // Make sure the first request is finished before making another one, so the rest of
            // them have the session cookie.
            getCsrfHeader();
            this.getAuthenticatedCharacter();

            // These pages trigger a "playerChange" event, so it is not necessary to load the player already here.
            if (['Home', 'Groups', 'GroupManagement'].indexOf(this.page) === -1) {
                this.getPlayer();
            }
        });
    },

    watch: {
        settings() {
            window.document.title = this.settings.customization_document_title;
        }
    },

    methods: {
        showMessage(text, type, timeout) {
            this.messageTxt = text;
            this.messageType = `alert-${type}`;
            if (timeout) {
                if (this.messageTimeout) {
                    window.clearTimeout(this.messageTimeout);
                    this.messageTimeout = null;
                }
                this.messageTimeout = window.setTimeout(() => {
                    this.messageTxt = '';
                }, timeout);
            }
        },

        updateRoute(moveFocus) {
            const oldPage = this.page;
            let hash = window.location.hash;
            if (hash.indexOf('?') !== -1) {
                hash = hash.substring(0, hash.indexOf('?'));
            }
            this.route = hash.substring(1).split('/');

            // handle routes that do not have a page
            if (['login-unknown', 'login', 'login-alt', 'login-custom'].indexOf(this.route[0]) !== -1) {
                authResult(
                    ['login-alt', 'login-custom'].indexOf(this.route[0]) !== -1 ? 'success' : '',
                    this
                );
                // Set hash value to redirect value from login or remove it, so that it does not appear in bookmarks,
                // for example.
                window.location.hash = this.loginRedirect;
                this.loginRedirect = '';
                return;
            } else if (this.route[0] === 'login-mail') {
                window.location.hash = 'SystemSettings/Mails';
                return;
            }

            // set page, fallback to Home
            if (this.pages.indexOf(this.route[0]) === -1) {
                this.route[0] = 'Home';
            }
            this.page = this.route[0];

            // On route changes to a different page, move focus to the main content so that
            // screen readers announce the new page. Stays in the navigation for
            // master-detail parameter changes within the same page. Not on initial page load.
            if (moveFocus && oldPage !== this.page) {
                this.$nextTick(() => {
                    const main = document.getElementById('main-content');
                    if (main) {
                        main.focus();
                    }
                });
            }

            /**
             * @param {string} [successMessageType]
             * @param vm The vue instance
             */
            function authResult(successMessageType, vm) {
                callApi(apis.auth.result.bind(apis.auth))
                    .then(data => {
                        if (data.success) {
                            if (successMessageType) {
                                vm.h.message(data.message, successMessageType, 5000);
                            }
                        } else {
                            vm.h.message(data.message, 'error');
                        }
                    })
                    .catch(error => {
                        window.console.error(error);
                    });
            }
        },

        getSettings(callback) {
            callApi(apis.settings.systemList.bind(apis.settings))
                .then(data => {
                    const settings = {};
                    for (const variable of data) {
                        settings[variable.name] =
                            ['navigationGeneralPlugins', 'navigationServices'].indexOf(variable.name) !== -1 ?
                            JSON.parse(variable.value) :
                            variable.value;
                    }
                    this.store.setSettings(settings);
                    this.settingsLoaded = true;

                    if (callback) {
                        callback();
                    }
                })
                .catch(() => {
                });
        },

        getAuthenticatedCharacter(ping) {
            callApi(apis.character.userCharacterShow.bind(apis.character))
                .then(data => {
                    if (!ping) { // don't update because it triggers watch events
                        this.authChar = data;
                    }
                    this.authLoaded = true;
                }, () => { // 403 usually
                    this.authChar = null;
                    this.store.setPlayer(null);
                    this.page = 'Home';
                    this.authLoaded = true;
                });
        },

        getPlayer() {
            callApi(apis.player.userPlayerShow.bind(apis.player))
                .then(data => {
                    this.store.setPlayer(data);
                }, () => { // 403 usually
                    this.store.setPlayer(null);
                    this.authChar = null;
                });
        },

        async logout() {
            try {
                try {
                    return await callApi(apis.auth.logout.bind(apis.auth));
                } catch {
                }
            } finally {
                //this.authChar = null;
                //this.store.setPlayer(null);
                window.location.hash = '';

                // This is necessary to get a new CSRF token from the new session.
                window.location.reload();
            }
        },
    },
}

function getCsrfHeader() {
    callApi(apis.auth.authCsrfToken.bind(apis.auth))
        .then(data => {
            setCsrfToken(data);
        }, () => {
            setCsrfToken('');
        });
}

</script>

<style lang="scss" scoped>
    .alert.app-alert {
        position: fixed;
        top: 60px;
        left: 25%;
        right: 25%;
        z-index: 5000;
    }

    #loader {
        position: fixed;
        top: 25px;
        left: 50%;
        width: 120px;
        height: 120px;
        margin-left: -60px;
        z-index: 5000;
        border: 16px solid #555;
        border-top: 16px solid #eee;
        border-radius: 50%;
        animation: spin 2s linear infinite;
    }
    @keyframes spin {
        0% { transform: rotate(0deg); }
        100% { transform: rotate(360deg); }
    }

    .footer {
        padding: 5px 0;
        position: absolute;
        bottom: 0;
        width: 100%;
        max-height: 75px;
        overflow-y: auto;
        text-align: center;

        .second-row {
            position: relative;
            padding-right: 59px;
            .brand {
                position: absolute;
                right: 0;
                background-color: var(--bs-body-bg);
                white-space: nowrap;
                img {
                    height: 12.25px;
                }
                a {
                    text-decoration: none;
                }
            }
        }
    }
</style>
