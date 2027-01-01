/**
 * Alpine.data('confirmLink') and Alpine.data('confirmForm') - confirm before navigating or
 * submitting, with the styled confirmation modal instead of native confirm().
 * The bodies live in confirm-link-component.js.
 */
import Alpine from '@alpinejs/csp';
import { confirmForm, confirmLink } from './confirm-link-component.js';

Alpine.data('confirmLink', confirmLink);
Alpine.data('confirmForm', confirmForm);
