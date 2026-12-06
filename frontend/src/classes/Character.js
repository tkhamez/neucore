
import {apis, callApi, callApiWithResponse} from "./NeucoreApi";
import Helper from "./Helper";

export default class Character {

    static buildCharacterMovements(data) {
        if (!data) {
            return [];
        }
        const movements = [];
        for (const removed of data.removedCharacters) {
            // noinspection JSIncompatibleTypesComparison
            if (removed.reason === 'moved') {
                removed.reason = 'removed';
                removed.playerName = removed.newPlayerName;
                removed.playerId = removed.newPlayerId;
            }
            // noinspection JSIncompatibleTypesComparison
            if (removed.reason === 'moved-owner-changed') {
                removed.reason = 'removed (owner changed)';
                removed.playerName = removed.newPlayerName;
                removed.playerId = removed.newPlayerId;
            }
            movements.push(removed);
        }
        for (const incoming of data.incomingCharacters) {
            // noinspection JSIncompatibleTypesComparison
            if (incoming.reason === 'moved') {
                incoming.reason = 'incoming';
                incoming.playerName = incoming.player.name;
                incoming.playerId = incoming.player.id;
            }
            // noinspection JSIncompatibleTypesComparison
            if (incoming.reason === 'moved-owner-changed') {
                incoming.reason = 'incoming (owner changed)';
                incoming.playerName = incoming.player.name;
                incoming.playerId = incoming.player.id;
            }
            movements.push(incoming);
        }
        return movements.sort((a, b) => a.removedDate - b.removedDate);
    }

    constructor(vm) {
        this.vm = vm;
        this.helper = new Helper(vm);
    }

    /**
     * @param {int} characterId
     * @param {function} [callback]
     * @param {string} [successMessage]
     */
    updateCharacter(characterId, callback, successMessage) {
        return callApiWithResponse(apis.character.updateRaw.bind(apis.character), {id: characterId})
            .then(({response}) => {
                if (response.statusCode === 204) {
                    this.helper.message(
                        'The character was removed because it was deleted or ' +
                        'no longer belongs to the same EVE account.',
                        'info'
                    );
                } else {
                    this.helper.message(successMessage || 'Character updated.', 'success');
                }
                if (typeof callback === typeof Function) {
                    callback();
                }
            })
            .catch(error => {
                // usually 403 (from Core) or 503 (ESI down)
                if (error.cause && error.cause.message) {
                    this.helper.message(error.cause.message, 'error');
                }
            });
    }

    /**
     * @param {int} characterId
     * @param {string|null} [adminReason]
     * @param {function} [callback]
     */
    deleteCharacter(characterId, adminReason, callback) {
        return callApi(apis.player.deleteCharacter.bind(apis.player), {id: characterId, adminReason: adminReason || ''})
            .then(() => {
                this.helper.message('Deleted character.', 'success');
                if (typeof callback === typeof Function) {
                    callback();
                }
            })
            .catch(() => { // 403 usually
                this.helper.message('Deletion denied.', 'error');
            });
    }
}
