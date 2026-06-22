import './bootstrap';
import { createInertiaApp } from '@inertiajs/react';
import '../css/app.css';
import { createRoot } from 'react-dom/client';
import Layout from './Components/Layout/Layout';
import { resolvePageComponent } from 'laravel-vite-plugin/inertia-helpers';
import { ThemeProvider } from './Context/ThemeContext';

createInertiaApp({
    resolve: name => {
        return resolvePageComponent(
            `./Pages/${name}.jsx`,
            import.meta.glob('./Pages/**/*.jsx')
        ).then(module => {
            module.default.layout = module.default.layout ?? ((page) => <Layout>{page}</Layout>);
            return module;
        });
    },
    setup({ el, App, props }) {
        createRoot(el).render(
            <ThemeProvider>
                <App {...props} />
            </ThemeProvider>
        );
    },
});
