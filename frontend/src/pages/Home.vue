<template>

<esi-tokens :eveLogins="eveLogins" :page="'Home'" ref="esiTokensModal"></esi-tokens>

<div v-cloak class="modal" id="passwordLoginModal" aria-labelledby="passwordLoginModalTitle">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="passwordLoginModalTitle">Login</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body form-group">
                <form action="#" method="post">
                    <label>
                        Account ID
                        <input name="username" autocomplete="username" type="text"
                               class="form-control" v-model="passwordLoginAccountId">
                    </label>
                    <label>
                        Password
                        <input name="password" autocomplete="current-password" type="password"
                               class="form-control" v-model="passwordLoginPassword">
                    </label>
                    <p class="mt-2">
                        <button type="submit" class="btn btn-primary"
                                @click.prevent="passwordLoginSubmit">Login</button>
                        {{ passwordLoginMessage }}
                    </p>
            </form>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="eveLoginsModal" aria-labelledby="eveLoginsModalTitle">
    <div v-cloak v-if="eveLogins" class="modal-dialog modal-xl">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="eveLoginsModalTitle">Add additional ESI Tokens</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close">
                </button>
            </div>
            <div class="modal-body">
                <p>
                    Here you can add additional tokens to existing characters.<br>
                    If you want to add more characters to your account use the EVE login button on the main page.
                </p>
                <div class="table-responsive">
                    <table class="table" aria-label="EVE logins">
                        <thead>
                            <tr>
                                <th>Name</th>
                                <th>Login</th>
                                <th>Description</th>
                                <th>Scopes</th>
                                <th title="Required roles in the game" class="text-with-tooltip">Roles</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="eveLogin in filteredEveLogins()" :key="eveLogin.name">
                                <td>{{ eveLogin.name }}</td>
                                <td>
                                    <a :href="`${loginHost}/login/${eveLogin.name}`"
                                       class="ms-1 char-login-button" title="EVE SSO Login">
                                        <img src="/img/eve_sso-short.png" alt="LOG IN with EVE Online">
                                    </a>
                                </td>
                                <td>{{ eveLogin.description }}</td>
                                <td>
                                    <span v-for="scope in eveLogin.esiScopes.split(' ')" :key="scope">
                                        {{ scope }}<br>
                                    </span>
                                </td>
                                <td>{{ eveLogin.eveRoles.join(', ') }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>

<div v-cloak v-if="authChar" class="modal fade" id="deleteCharModal" aria-labelledby="deleteCharModalTitle">
    <div class="modal-dialog">
        <div v-if="charToDelete" class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="deleteCharModalTitle">Delete Character</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <p>
                    Are you sure you want to delete this character?
                    You will lose the associated groups.
                </p>
                <p class="text-warning">{{ charToDelete.name }}</p>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-danger" data-bs-dismiss="modal" v-on:click="deleteChar()">
                    DELETE character
                </button>
            </div>
        </div>
    </div>
</div>

<div class="container-fluid">

    <div class="card mt-3 mb-3">
        <div class="card-body">
            <title-logo></title-logo>
            <!-- not logged-in -->
            <template v-cloak v-if="authLoaded && !authChar">
                <p>Click the button below to login through <em>EVE Online SSO</em>.</p>
                <a :href="`${loginHost}/login/${loginNames.default}${redirectQuery}`">
                    <img src="../assets/EVE_SSO_Login_Buttons_Large_Black.png" alt="LOG IN with EVE Online">
                </a>
                <p class="small mb-0">
                    <br>
                    <a href="#" @click.prevent="passwordLoginShow">Password login</a>
                </p>
            </template>
            <!-- logged-in -->
            <template v-cloak v-if="authChar">
                <p>Add your other characters by logging in with EVE SSO.</p>
                <p>
                    <a :href="`${loginHost}/login/${loginNames.default}`">
                        <img src="/img/eve_sso.png" alt="LOG IN with EVE Online"
                             title="Login to add another character.">
                    </a>
                </p>
                <button href="#" class="btn btn-secondary nc-btn-xs fw-normal p-2"
                        data-bs-toggle="modal" data-bs-target="#eveLoginsModal">
                    Add additional ESI tokens
                </button>
            </template>
        </div>
    </div>
    <div class="card mb-3">
        <!-- not logged-in -->
        <template v-cloak v-if="authLoaded && !authChar && markdownLoginText">
            <div class="card-body pb-0" v-html="markdownLoginText"></div>
        </template>
        <!-- logged-in -->
        <template v-cloak v-if="authChar && markdownHtml">
            <div class="card-body pb-0" v-html="markdownHtml"></div>
        </template>
    </div>

    <div v-cloak v-if="player && deactivated.withoutDelay" class="alert"
         :class="deactivated.withDelay ? 'alert-danger' : 'alert-warning'">
        <span v-if="deactivated.withDelay">
            Groups for this account are <strong>disabled</strong>
        </span>
        <span v-else-if="deactivated.withoutDelay">
            Groups for this account will be <strong>disabled</strong> soon
        </span>
        because one or more characters do not have a valid ESI token.<br>
        Note: Deleted characters will be removed automatically within 1 to 2 days.
    </div>

    <div v-cloak v-if="player">
        <div class="row">
            <div class="col-lg-8">
                <h2>Characters</h2>
                <div class="row row-cols-2 row-cols-md-3 row-cols-xxl-4 g-4">
                    <div v-for="char in player.characters" :key="char.id" class="col border-secondary">
                        <div class="card h-100">
                            <div class="card-header">
                                <img :src="h.characterPortrait(char.id, 32)" alt="portrait">
                                {{ char.name }}
                            </div>
                            <div class="card-body">
                                <p class="card-text">
                                    <span class="text-muted">Corporation: </span>
                                        <span v-if="char.corporation">{{ char.corporation.name }}</span>
                                    <br>
                                    <span class="text-muted">Alliance: </span>
                                    <span v-if="char.corporation && char.corporation.alliance">
                                        {{ char.corporation.alliance.name }}
                                    </span>
                                </p>
                            </div>
                            <div class="card-footer">
                                <span v-if="char.main" class="badge bg-warning me-1">Main</span>
                                <a v-if="!char.main" class="btn btn-primary nc-btn-xs fw-normal me-1" href="#"
                                   v-on:click.prevent="makeMain(char.id)">Make Main</a>

                                <a class="btn btn-primary nc-btn-xs fw-normal me-1" href="#"
                                   v-on:click.prevent="update(char.id)">Update character</a>
                                <a v-if="authChar && authChar.id !== char.id &&
                                         settings.allow_character_deletion === '1'"
                                   class="btn btn-danger nc-btn-xs"
                                   v-on:click.prevent="askDeleteChar(char.id, char.name)"
                                   href="#" title="Delete"><span role="img" class="fas fa-trash-alt"></span></a>

                                <br>

                                <a href="#" class="fw-normal me-1"
                                   v-on:click.prevent="showEsiTokens(char, char.validToken === false)"
                                   :class="{
                                          'btn btn-success nc-btn-xs': char.validToken,
                                          'btn btn-info nc-btn-xs mt-1': char.validToken === null,
                                          'btn btn-danger btn-sm mt-1': char.validToken === false,
                                   }"
                                   :title="char.validToken ? 'Valid default ESI token' :
                                           (char.validToken === null ? 'No default ESI token' :
                                            'Invalid default ESI token')"
                                >
                                    ESI tokens
                                </a>
                                <a v-if="!char.validToken" :href="`${loginHost}/login/${loginNames.default}`"
                                   class="char-login-button" :title="`Login in with: ${char.name}`">
                                    <img v-if="char.validToken === false" src="/img/eve_sso-short.png"
                                         alt="LOG IN with EVE Online">
                                    <img v-else src="/img/eve_sso-short-small.png"
                                         alt="LOG IN with EVE Online">
                                </a>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-lg-4">
                <div class="player-headline">
                    <h2 class="me-2">Account</h2>
                    <span class="text-muted">{{ player.name }} #{{ player.id }}</span>
                </div>
                <div class="card border-secondary mb-3">
                    <div class="card-header groups-headline">
                        <h3 class="me-2 mb-0">Groups</h3>
                        <span v-if="player.status === 'managed'" class="text-muted"> (manually managed)</span>
                    </div>
                    <ul class="list-group list-group-flush" :class="{ 'groups-disabled': deactivated.withDelay }">
                        <li v-for="group in player.groups" :key="group.id" class="list-group-item">
                            {{ group.name }}
                        </li>
                    </ul>
                </div>
                <div v-if="player.roles.length > 1" class="card border-secondary mb-3" >
                    <h3 class="card-header">Roles</h3>
                    <ul class="list-group list-group-flush">
                        <li v-for="role in playerRoles" :key="role" class="list-group-item">
                            {{ role }}
                        </li>
                    </ul>
                </div>
            </div>
        </div> <!-- row -->
    </div> <!-- if authenticated -->
</div> <!-- container -->
</template>

<script>
import {toRef} from "vue";
import {Modal} from "bootstrap";
import markdownIt from 'markdown-it';
import {light as mdEmoji} from 'markdown-it-emoji'
import mdSup from 'markdown-it-sup';
import mdSub from 'markdown-it-sub';
import mdIns from 'markdown-it-ins';
import mdAbbr from 'markdown-it-abbr';
import mdMark from 'markdown-it-mark';
import mdAttrs from 'markdown-it-attrs';
import {apis, callApi} from '../classes/NeucoreApi';
import Data from "../classes/Data";
import Character from "../classes/Character";
import Helper from "../classes/Helper";
import MarkdownConfiguration from "../classes/MarkdownConfiguration";
import TitleLogo from './Home--title-logo.vue';
import EsiTokens from "../components/EsiTokens.vue";

export default {
    components: {
        EsiTokens,
        TitleLogo,
    },

    inject: ['store'],

    props: {
        route: Array,
        authLoaded: Boolean,
        authChar: Object,
    },

    data() {
        return {
            h: new Helper(this),
            settings: toRef(this.store.state, 'settings'),
            player: toRef(this.store.state, 'player'),
            loginNames: Data.loginNames,
            deactivated: {},
            charToDelete: null,
            md: null,
            markdownHtml: '',
            markdownLoginText: '',
            loginHost: '',
            redirectQuery: '',
            eveLogins: null,
            deleteCharModal: null,
            passwordLoginModal: null,
            passwordLoginAccountId: '',
            passwordLoginPassword: '',
            passwordLoginMessage: '',
        }
    },

    computed: {
        playerRoles() {
            return this.player.roles.filter(role => role !== 'user');
        }
    },

    created() {
        this.md = markdownIt({ typographer: true })
            .use(mdEmoji)
            .use(mdSup)
            .use(mdSub)
            .use(mdIns)
            .use(mdAbbr)
            .use(mdMark)
            .use(mdAttrs, MarkdownConfiguration.attributesOptions)
        ;
        this.md.renderer.rules.emoji = (token, idx) => {
            return `<span class="emoji">${token[idx].content}</span>`;
        };
    },

    mounted() { // after "redirect" from another page
        window.scrollTo(0, 0);
        this.emitter.emit('playerChange'); // Ensure group memberships are up-to-date.

        this.loginHost = Data.envVars.backendHost;

        getEveLogins(this);
    },

    watch: {
        settings() {
            this.markdownHtml = this.md.render(this.settings.customization_home_markdown);
            this.markdownLoginText = this.md.render(this.settings.customization_login_text);
            loginAddRedirect(this);
        },

        player() {
            checkDeactivated(this);
        },
    },

    methods: {
        makeMain(characterId) {
            callApi(apis.player.setMain.bind(apis.player), {cid: characterId})
                .then(() => {
                    this.emitter.emit('playerChange');
                })
                .catch(() => { // 403 usually
                });
        },

        update(characterId) {
            void (new Character(this)).updateCharacter(characterId, () => {
                this.emitter.emit('playerChange');
            });
        },

        askDeleteChar(characterId, characterName) {
            this.charToDelete = {
                id: characterId,
                name: characterName,
            };
            this.deleteCharModal = new Modal('#deleteCharModal');
            this.deleteCharModal.show();
        },

        deleteChar() {
            void (new Character(this)).deleteCharacter(this.charToDelete.id, null, () => {
                this.emitter.emit('playerChange');
            });
            if (this.deleteCharModal) {
                this.deleteCharModal.hide();
            }
            this.charToDelete = null;
        },

        showEsiTokens(character, showInvalid) {
            this.$refs.esiTokensModal.showModal(character, showInvalid);
        },

        filteredEveLogins() {
            return this.eveLogins.filter(eveLogin => {
                return eveLogin.name.indexOf(Data.loginPrefixProtected) !== 0 ||
                       eveLogin.name === Data.loginNames.tracking
            });
        },

        passwordLoginShow() {
            if (!this.passwordLoginModal) {
                this.passwordLoginModal = new Modal('#passwordLoginModal');
            }
            this.passwordLoginMessage = '';
            this.passwordLoginAccountId = '';
            this.passwordLoginPassword = '';
            this.passwordLoginModal.show();
        },

        async passwordLoginSubmit() {
            this.passwordLoginMessage = '';
            // a resolved promise means the login succeeded (204), errors land in the catch
            try {
                await callApi(
                    apis.auth.userAuthPasswordLogin.bind(apis.auth),
                    {playerId: this.passwordLoginAccountId, password: this.passwordLoginPassword}
                );
                this.passwordLoginMessage = 'Success';
                window.location.reload();
            } catch {
                this.passwordLoginMessage = 'Login failed.';
            }
        },
    }
}

function loginAddRedirect(vm) {
    if (vm.authChar || window.location.hash.length <= 1) {
        return;
    }

    vm.redirectQuery = `?redirect=${window.location.hash.substring(1)}`;

    // Add redirect query to log in links in custom markdown
    const markdownHtml = document.createElement("div");
    markdownHtml.innerHTML = vm.markdownLoginText;
    for (const link of markdownHtml.getElementsByTagName('a')) {
        const href = link.getAttribute('href');
        if (href.indexOf('/login/') === 0) {
            link.setAttribute('href', href + vm.redirectQuery);
        }
    }
    vm.markdownLoginText = markdownHtml.innerHTML;
}

function checkDeactivated(vm) {
    if (!vm.player) {
        return;
    }

    callApi(apis.player.groupsDisabled.bind(apis.player))
        .then(data => {
            vm.deactivated = data;
        })
        .catch(() => { // 403 usually
        });
}

function getEveLogins(vm) {
    callApi(apis.settings.userSettingsEveLoginList.bind(apis.settings))
        .then(data => {
            vm.eveLogins = data;
        })
        .catch(() => {
        });
}
</script>

<style lang="scss" scoped>
    .player-headline,
    .groups-headline {
        position: relative;

        h2,
        h3 {
            display: inline-block;
        }
    }

    .char-login-button img {
        position: relative;
        top: 2px;
    }

    .groups-disabled {
        text-decoration: line-through;
    }
</style>
