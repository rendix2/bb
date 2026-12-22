// The script of the forum layout (app/UI/Forum/@layout.latte), which does not use app.js (that one brings Bootstrap 5 and
// the DataGrid): Naja does the AJAX and nette-forms validates the forms in the browser, set up as in app.js.
import naja from 'naja';
import netteForms from 'nette-forms';

document.addEventListener('DOMContentLoaded', () => {
    naja.formsHandler.netteForms = netteForms;
    naja.initialize();
});
