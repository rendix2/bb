// jQuery for scripts outside of the bundle (classic scripts of a page run before a module: they cannot use it at once)
import jQuery from 'jquery';

window.jQuery = jQuery;
window.$ = jQuery;
