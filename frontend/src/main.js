
// bootstrap JS
import 'bootstrap';

// Font Awesome (contains font files)
import '../node_modules/@fortawesome/fontawesome-free/css/all.css';

// Vue.js
import {createApp} from 'vue';

// vue3-multiselect CSS (Component is imported where it is used)
import '@suadelabs/vue3-multiselect/dist/vue3-multiselect.css';


// app

import {createNanoEvents} from 'nanoevents';
import store from "./store";
import "./index.scss";
import App from './App.vue';

// Remove the static fallback from index.html; it stays visible only in browsers
// that cannot run this application (no JavaScript / no ES module support).
document.getElementById('app-fallback')?.remove();

/**
 * Fix ARIA attributes on vue3-multiselect elements.
 * The component sets role="combobox" without required aria-expanded/aria-controls,
 * sets aria-controls="listbox-null" (invalid reference) on the input,
 * and tabindex="1" on tag remove icons.
 * @param {ParentNode} root
 */
function fixMultiselectAria(root) {
    // Fix the combobox container: set initial aria-expanded based on active state
    root.querySelectorAll('.multiselect[role="combobox"]').forEach(el => {
        el.setAttribute('aria-expanded', el.classList.contains('multiselect--active') ? 'true' : 'false');
    });

    // Fix invalid aria-controls="listbox-null" on the input element
    root.querySelectorAll('.multiselect__input[aria-controls="listbox-null"]').forEach(input => {
        const multiselect = input.closest('.multiselect');
        const listbox = multiselect?.querySelector('.multiselect__content');
        if (listbox) {
            // Generate a unique ID and assign it to the listbox
            const listboxId = `multiselect-listbox-${Math.random().toString(36).substring(2, 9)}`;
            listbox.id = listboxId;
            listbox.setAttribute('role', 'listbox');
            input.setAttribute('aria-controls', listboxId);
        } else {
            // No listbox found, remove the invalid attribute
            input.removeAttribute('aria-controls');
        }
    });

    // Fix tabindex="1" on tag remove icons (should be 0 for natural tab order)
    root.querySelectorAll('.multiselect__tag-icon[tabindex="1"]').forEach(icon => {
        icon.setAttribute('tabindex', '0');
    });
}

// Observe DOM changes: new multiselects AND class changes (open/close state)
const observer = new MutationObserver(mutations => {
    mutations.forEach(mutation => {
        // Handle class changes on multiselect elements (open/close)
        if (mutation.type === 'attributes' && mutation.attributeName === 'class') {
            const el = mutation.target;
            if (el.classList?.contains('multiselect') && el.getAttribute('role') === 'combobox') {
                el.setAttribute('aria-expanded', el.classList.contains('multiselect--active') ? 'true' : 'false');
            }
            return;
        }

        // Handle newly added nodes
        mutation.addedNodes.forEach(node => {
            if (node.nodeType === Node.ELEMENT_NODE) {
                if (node.classList?.contains('multiselect')) {
                    fixMultiselectAria(node.parentElement);
                } else {
                    fixMultiselectAria(node);
                }
            }
        });
    });
});

const app = createApp(App);

app.config.globalProperties.emitter = createNanoEvents();
app.config.globalProperties.globalStore = store;

app.provide('store', store)
app.mount('#app');

// Initial fix and observe DOM changes (including class changes for open/close state)
fixMultiselectAria(document);
observer.observe(document.body, {childList: true, subtree: true, attributes: true, attributeFilter: ['class']});
