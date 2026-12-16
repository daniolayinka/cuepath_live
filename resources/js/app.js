import "../css/app.css";
import "../css/brand-typography.css";
import "../css/brand-tokens.css";
import { createApp, h } from "vue";
import { createInertiaApp } from "@inertiajs/vue3";
const pages = import.meta.glob("./Pages/*.vue");
createInertiaApp({
    resolve: async (name) => (await pages[`./Pages/${name}.vue`]()).default,
    setup({ el, App, props, plugin }) {
        createApp({ render: () => h(App, props) })
            .use(plugin)
            .mount(el);
    },
});
