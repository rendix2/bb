// The script of the forum layout (app/UI/Forum/@layout.latte), which does not use app.js (that one brings the DataGrid):
// Bootstrap 5 and jQuery from npm, Naja does the AJAX and nette-forms validates the forms in the browser.
// The import of Bootstrap also starts its data-api (data-bs-*).
import 'bootstrap';
import 'bootstrap/dist/css/bootstrap.min.css';
import './cards.css';
import '@fortawesome/fontawesome-free/css/all.css';
import './jquery-global.js';
import naja from 'naja';
import netteForms from 'nette-forms';

document.addEventListener('DOMContentLoaded', () => {
    naja.formsHandler.netteForms = netteForms;
    naja.initialize();
});
