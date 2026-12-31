import '@fontsource/hind-siliguri/400.css';
import '@fontsource/hind-siliguri/500.css';
import '@fontsource/hind-siliguri/600.css';
import '@fontsource/hind-siliguri/700.css';
import '../css/app.css';
import { createApp } from 'vue';
import App from './App.vue';
import Grid from './components/Grid.vue';
import Icon from './components/Icon.vue';
import Fields from './components/Fields.vue';
import Modal from './components/Modal.vue';
import { router } from './router';
import * as util from './util';

const app = createApp(App).use(router);
app.component('Icon', Icon).component('Grid', Grid).component('Fields', Fields).component('Modal', Modal);
app.config.globalProperties.$u = util;
app.config.errorHandler = (error) => {
    if (!error?.handled) console.error(error);
};
app.mount('#app');

window.addEventListener('unhandledrejection', (e) => {
    if (e.reason?.handled) e.preventDefault();
});

if ('serviceWorker' in navigator && import.meta.env.PROD) {
    navigator.serviceWorker.register('/sw.js');
}
