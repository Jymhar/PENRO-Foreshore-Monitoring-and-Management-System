/**
 * Application JavaScript entry point.
 *
 * Livewire 4 supplies Alpine.js and its own runtime through `@livewireScripts`.
 * Leaflet powers the Southern Leyte location map; the location page creates a
 * constrained map instance from the bundled global.
 */
import L from 'leaflet';
import 'leaflet/dist/leaflet.css';

window.L = L;
