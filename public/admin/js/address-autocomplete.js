(function () {
    'use strict';

    const MIN_QUERY_LENGTH = 3;
    const DEBOUNCE_MS = 350;
    const PHOTON_URL = 'https://photon.komoot.io/api/';
    const NOMINATIM_URL = 'https://nominatim.openstreetmap.org/search';

    const FIELD_NAMES = {
        address1: ['address1', 'address_line1', 'address_line_1', 'shipping_address1', 'billing_address1'],
        address2: ['address2', 'address_line2', 'address_line_2', 'shipping_address2', 'billing_address2'],
        city: ['city', 'town', 'locality'],
        state: ['state', 'province', 'region'],
        country: ['country'],
        pincode: ['pincode', 'pin_code', 'postcode', 'postal_code', 'zip'],
    };

    function debounce(callback, wait) {
        let timeout;

        return function (...args) {
            window.clearTimeout(timeout);
            timeout = window.setTimeout(() => callback.apply(this, args), wait);
        };
    }

    function uniqueParts(parts) {
        const seen = new Set();

        return parts
            .map(part => (part || '').toString().trim())
            .filter(Boolean)
            .filter(part => {
                const key = part.toLowerCase();

                if (seen.has(key)) {
                    return false;
                }

                seen.add(key);
                return true;
            });
    }

    function joinParts(parts, separator = ', ') {
        return uniqueParts(parts).join(separator);
    }

    function selectorValue(value) {
        if (window.CSS && typeof window.CSS.escape === 'function') {
            return window.CSS.escape(value);
        }

        return value.replace(/\\/g, '\\\\').replace(/"/g, '\\"');
    }

    function findField(scope, names) {
        for (const name of names) {
            const escaped = selectorValue(name);
            const direct = scope.querySelector(`[name="${escaped}"]`);

            if (direct) {
                return direct;
            }

            const nested = scope.querySelector(`[name$="[${escaped}]"]`);

            if (nested) {
                return nested;
            }
        }

        return null;
    }

    function closestFieldContainer(field) {
        return field.closest('.col-12, .col-md-12, .col-md-8, .col-md-6, .col-md-4, .col-md-3, .col-md-2, .col-md-1, .form-group, .mb-3') || field.parentElement;
    }

    function buildFields(addressField) {
        const scope = addressField.closest('form') || addressField.closest('.modal') || document;

        return {
            scope,
            address1: addressField,
            address2: findField(scope, FIELD_NAMES.address2),
            city: findField(scope, FIELD_NAMES.city),
            state: findField(scope, FIELD_NAMES.state),
            country: findField(scope, FIELD_NAMES.country),
            pincode: findField(scope, FIELD_NAMES.pincode),
        };
    }

    function setFieldValue(field, value) {
        if (!field || field.readOnly || field.disabled) {
            return;
        }

        field.value = value || '';
        field.dispatchEvent(new Event('input', { bubbles: true }));
        field.dispatchEvent(new Event('change', { bubbles: true }));
    }

    function normalizePhotonFeature(feature) {
        const props = feature.properties || {};
        const city = props.city || props.town || props.village || props.county || '';
        const addressLine = joinParts([props.housenumber, props.street || props.name], ' ');
        const address2 = props.district || props.suburb || props.neighbourhood || props.locality || '';
        const label = joinParts([
            props.name,
            props.housenumber && props.street ? joinParts([props.housenumber, props.street], ' ') : '',
            address2,
            city,
            props.state,
            props.postcode,
            props.country,
        ]);

        return {
            label,
            source: 'Photon',
            address1: addressLine || props.name || '',
            address2,
            city,
            state: props.state || '',
            country: props.country || '',
            pincode: props.postcode || '',
        };
    }

    function normalizeNominatimResult(result) {
        const address = result.address || {};
        const road = address.road || address.pedestrian || address.residential || address.path || '';
        const houseAndRoad = joinParts([address.house_number, road], ' ');
        const address2 = address.suburb || address.neighbourhood || address.quarter || address.city_district || '';
        const city = address.city || address.town || address.village || address.municipality || address.county || '';

        return {
            label: result.display_name || joinParts([houseAndRoad, address2, city, address.state, address.postcode, address.country]),
            source: 'Nominatim',
            address1: houseAndRoad || address.name || result.name || '',
            address2,
            city,
            state: address.state || '',
            country: address.country || '',
            pincode: address.postcode || '',
        };
    }

    async function searchPhoton(query) {
        const url = new URL(PHOTON_URL);
        url.searchParams.set('q', query);
        url.searchParams.set('limit', '6');

        const response = await fetch(url.toString(), {
            headers: { Accept: 'application/json' },
        });

        if (!response.ok) {
            throw new Error('Photon request failed');
        }

        const payload = await response.json();

        return (payload.features || [])
            .map(normalizePhotonFeature)
            .filter(result => result.label);
    }

    async function searchNominatim(query) {
        const url = new URL(NOMINATIM_URL);
        url.searchParams.set('format', 'jsonv2');
        url.searchParams.set('addressdetails', '1');
        url.searchParams.set('limit', '6');
        url.searchParams.set('q', query);

        const response = await fetch(url.toString(), {
            headers: { Accept: 'application/json' },
        });

        if (!response.ok) {
            throw new Error('Nominatim request failed');
        }

        const payload = await response.json();

        return (payload || [])
            .map(normalizeNominatimResult)
            .filter(result => result.label);
    }

    async function searchAddress(query) {
        try {
            const photonResults = await searchPhoton(query);

            if (photonResults.length > 0) {
                return photonResults;
            }
        } catch (error) {
            console.warn('Photon address search failed:', error);
        }

        try {
            return await searchNominatim(query);
        } catch (error) {
            console.warn('Nominatim address search failed:', error);
            return [];
        }
    }

    function createAutocompleteNode() {
        const wrapper = document.createElement('div');
        wrapper.className = 'col-12 osm-address-autocomplete';
        wrapper.innerHTML = [
            '<label class="form-label">Search Address</label>',
            '<div class="position-relative">',
            '  <div class="input-group">',
            '    <span class="input-group-text bg-white"><i class="ti ti-map-search"></i></span>',
            '    <input type="search" class="form-control osm-address-search" autocomplete="off" placeholder="Search address or type manually below">',
            '  </div>',
            '  <div class="list-group position-absolute top-100 start-0 end-0 shadow-sm d-none osm-address-results" style="z-index: 1065; max-height: 260px; overflow-y: auto;"></div>',
            '</div>',
            '<div class="form-text osm-address-message">Manual entry is always allowed.</div>',
        ].join('');

        return wrapper;
    }

    function setMessage(wrapper, text) {
        const message = wrapper.querySelector('.osm-address-message');

        if (message) {
            message.textContent = text || 'Manual entry is always allowed.';
        }
    }

    function clearResults(resultsNode) {
        resultsNode.innerHTML = '';
        resultsNode.classList.add('d-none');
    }

    function fillAddress(fields, result) {
        setFieldValue(fields.address1, result.address1 || result.label);
        setFieldValue(fields.address2, result.address2);
        setFieldValue(fields.city, result.city);
        setFieldValue(fields.state, result.state);
        setFieldValue(fields.country, result.country);
        setFieldValue(fields.pincode, result.pincode);
    }

    function renderResults(resultsNode, fields, wrapper, results) {
        clearResults(resultsNode);

        if (results.length === 0) {
            setMessage(wrapper, 'No suggestions found. Enter the complete address manually.');
            return;
        }

        const fragment = document.createDocumentFragment();

        results.forEach(result => {
            const button = document.createElement('button');
            button.type = 'button';
            button.className = 'list-group-item list-group-item-action';

            const title = document.createElement('div');
            title.className = 'fw-semibold';
            title.textContent = result.label;

            const meta = document.createElement('small');
            meta.className = 'text-muted';
            meta.textContent = result.source;

            button.appendChild(title);
            button.appendChild(meta);
            button.addEventListener('click', () => {
                fillAddress(fields, result);
                clearResults(resultsNode);
                setMessage(wrapper, 'Address details filled. You can still edit any field.');
            });

            fragment.appendChild(button);
        });

        resultsNode.appendChild(fragment);
        resultsNode.classList.remove('d-none');
        setMessage(wrapper, 'Select a suggestion or enter the complete address manually.');
    }

    function initAddressAutocomplete(addressField) {
        if (addressField.dataset.osmAddressAutocompleteReady === '1' || addressField.readOnly || addressField.disabled) {
            return;
        }

        const fields = buildFields(addressField);
        const container = closestFieldContainer(addressField);

        if (!container || !container.parentElement) {
            return;
        }

        const wrapper = createAutocompleteNode();
        const searchInput = wrapper.querySelector('.osm-address-search');
        const resultsNode = wrapper.querySelector('.osm-address-results');

        container.parentElement.insertBefore(wrapper, container);
        addressField.dataset.osmAddressAutocompleteReady = '1';

        const runSearch = debounce(async () => {
            const query = searchInput.value.trim();

            if (query.length < MIN_QUERY_LENGTH) {
                clearResults(resultsNode);
                setMessage(wrapper, 'Manual entry is always allowed.');
                return;
            }

            setMessage(wrapper, 'Searching address suggestions...');
            const results = await searchAddress(query);
            renderResults(resultsNode, fields, wrapper, results);
        }, DEBOUNCE_MS);

        searchInput.addEventListener('input', runSearch);
        searchInput.addEventListener('keydown', event => {
            if (event.key === 'Escape') {
                clearResults(resultsNode);
            }
        });

        document.addEventListener('click', event => {
            if (!wrapper.contains(event.target)) {
                clearResults(resultsNode);
            }
        });
    }

    function initAddressAutocompletes(scope = document) {
        const fields = scope.querySelectorAll([
            'input[name="address1"]',
            'textarea[name="address1"]',
            'input[name$="[address1]"]',
            'textarea[name$="[address1]"]',
            'input[data-address-autocomplete]',
            'textarea[data-address-autocomplete]',
        ].join(','));

        fields.forEach(initAddressAutocomplete);
    }

    document.addEventListener('DOMContentLoaded', () => initAddressAutocompletes());
    document.addEventListener('shown.bs.modal', event => initAddressAutocompletes(event.target));
    window.initAddressAutocompletes = initAddressAutocompletes;
})();
