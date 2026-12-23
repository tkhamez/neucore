
// bootstrap JS
import 'bootstrap';

// Font Awesome (contains font files)
import '../node_modules/@fortawesome/fontawesome-free/css/all.css';

// Vue.js
import {createApp} from 'vue';

// vue-multiselect CSS (Component is imported where it is used)
import 'vue-multiselect/dist/vue-multiselect.min.css';


// app

import {createNanoEvents} from 'nanoevents';
import store from "./store";
import "./index.scss";
import App from './App.vue';

// Remove the static fallback from index.html; it stays visible only in browsers
// that cannot run this application (no JavaScript / no ES module support).
document.getElementById('app-fallback')?.remove();

/**
 * vue-multiselect sets ARIA attributes that may reference elements which are
 * not present in the DOM:
 * - aria-controls="listbox-{id}" is set at all times, but the listbox is only
 *   rendered when the dropdown is open (and may be teleported outside .multiselect)
 * - aria-activedescendant="{id}-{pointer}" may reference an option that does not
 *   exist after the options were filtered or loaded asynchronously
 * Both result in dangling references, which Lighthouse flags as invalid ARIA values.
 * Additionally, the tag remove icons have tabindex="1", which creates an explicit
 * navigation order that Lighthouse flags.
 * Sync these attributes with the actual DOM state. Only modify attributes when
 * the value actually changes, to avoid triggering the observer in a loop.
 */
function syncMultiselectAriaControls() {
    document.querySelectorAll('.multiselect__input[id]').forEach(input => {
        // aria-controls: only reference the listbox when it exists
        const listboxId = `listbox-${input.id}`;
        if (document.getElementById(listboxId)) {
            if (input.getAttribute('aria-controls') !== listboxId) {
                input.setAttribute('aria-controls', listboxId);
            }
        } else if (input.hasAttribute('aria-controls')) {
            input.removeAttribute('aria-controls');
        }

        // aria-activedescendant: only keep it when the referenced option exists
        const activedescendant = input.getAttribute('aria-activedescendant');
        if (activedescendant && !document.getElementById(activedescendant)) {
            input.removeAttribute('aria-activedescendant');
        }
    });

    // tabindex="1" on tag remove icons creates an explicit navigation order.
    // Change it to tabindex="0" for natural tab order.
    document.querySelectorAll('.multiselect__tag-icon[tabindex="1"]').forEach(icon => {
        icon.setAttribute('tabindex', '0');
    });
}

// Sync on:
// - open/close (class change on .multiselect)
// - the library setting/changing aria-controls or aria-activedescendant on inputs
// - the listbox/options being added/removed (childList, e.g. via teleport or AJAX)
const multiselectObserver = new MutationObserver(mutations => {
    for (const mutation of mutations) {
        if (mutation.type === 'attributes') {
            if (mutation.attributeName === 'class'
                && mutation.target.classList?.contains('multiselect')) {
                syncMultiselectAriaControls();
                return;
            }
            if ((mutation.attributeName === 'aria-activedescendant'
                    || mutation.attributeName === 'aria-controls')
                && mutation.target.classList?.contains('multiselect__input')) {
                syncMultiselectAriaControls();
                return;
            }
        } else if (mutation.type === 'childList') {
            const relevant = [...mutation.addedNodes, ...mutation.removedNodes].some(node => {
                if (node.nodeType !== Node.ELEMENT_NODE) return false;
                return node.classList?.contains('multiselect')
                    || node.classList?.contains('multiselect__content-wrapper')
                    || node.classList?.contains('multiselect__element')
                    || node.classList?.contains('multiselect__tag')
                    || node.querySelector?.('.multiselect, .multiselect__content-wrapper, .multiselect__element, .multiselect__tag');
            });
            if (relevant) {
                syncMultiselectAriaControls();
                return;
            }
        }
    }
});

const app = createApp(App);

app.config.globalProperties.emitter = createNanoEvents();
app.config.globalProperties.globalStore = store;

app.provide('store', store)
app.mount('#app');

multiselectObserver.observe(document.body, {
    childList: true,
    subtree: true,
    attributes: true,
    attributeFilter: ['class', 'aria-activedescendant', 'aria-controls'],
});
syncMultiselectAriaControls();
