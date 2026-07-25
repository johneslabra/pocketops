import './bootstrap';

/*
 * Bootstrap's JS bundle provides the dropdown, offcanvas and modal behaviour.
 * Alpine is NOT imported here — Livewire 3 ships and starts its own copy, and a
 * second instance would double-initialise every x-data component on the page.
 */
import * as bootstrap from 'bootstrap';

window.bootstrap = bootstrap;

/**
 * Livewire replaces DOM nodes on every update, which orphans any Bootstrap
 * instance attached to the old node. Re-initialising after each morph keeps
 * dropdowns and tooltips working on polled surfaces like the dashboard.
 */
document.addEventListener('livewire:navigated', initialiseBootstrapWidgets);
document.addEventListener('DOMContentLoaded', initialiseBootstrapWidgets);

function initialiseBootstrapWidgets() {
    document
        .querySelectorAll('[data-bs-toggle="tooltip"]')
        .forEach((element) => bootstrap.Tooltip.getOrCreateInstance(element));
}
