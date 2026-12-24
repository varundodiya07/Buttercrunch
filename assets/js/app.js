/* STREAMING_CHUNK:Initializing application DOM event listeners... */
/**
 * ButterCrunch Dynamic JavaScript & AJAX Engine
 */

document.addEventListener('DOMContentLoaded', () => {

    /* =========================================
       1. ADVANCED REAL-TIME SEARCH SYSTEM
       ========================================= */

    const DEBOUNCE_DELAY = 180;

    // Separate controller for each search input
    const searchControllers = new Map();

    function escapeHTML(str) {
        return String(str).replace(/[&<>"']/g, char => ({
            '&': '&amp;',
            '<': '&lt;',
            '>': '&gt;',
            '"': '&quot;',
            "'": '&#039;'
        }[char]));
    }

    // Highlight matching search text
    function highlightMatch(text, query) {
        const escapedText = escapeHTML(text);

        if (!query) return escapedText;

        const escapedQuery = query.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
        const regex = new RegExp(`(${escapedQuery})`, 'gi');

        return escapedText.replace(regex, '<mark class="search-highlight">$1</mark>');
    }

    function getDropdown(input) {

        // Existing main search dropdown
        if (input.id === 'ajax-search') {
            const existingDropdown = document.getElementById('search-results');
            if (existingDropdown) return existingDropdown;
        }

        // Search dropdown already attached to input
        if (input._searchDropdown) {
            return input._searchDropdown;
        }

        // Create dynamic dropdown
        const parent = input.parentElement;

        if (!parent) return null;

        // Make parent relative for absolute dropdown
        const currentPosition = window.getComputedStyle(parent).position;

        if (currentPosition === 'static') {
            parent.style.position = 'relative';
        }

        const dropdown = document.createElement('div');

        dropdown.className = 'search-dropdown';
        dropdown.style.cssText = `
            position: absolute;
            top: calc(100% + 6px);
            left: 0;
            right: 0;
            background: #ffffff;
            border-radius: 12px;
            border: 1px solid #eee;
            box-shadow: 0 12px 35px rgba(0,0,0,0.15);
            overflow-y: auto;
            max-height: 420px;
            z-index: 9999;
            display: none;
        `;

        parent.appendChild(dropdown);

        input._searchDropdown = dropdown;

        return dropdown;
    }

    async function executeSearch(query, input, dropdown) {

        if (!dropdown) return;

        // Abort previous request for THIS input
        if (searchControllers.has(input)) {
            searchControllers.get(input).abort();
        }

        const controller = new AbortController();

        searchControllers.set(input, controller);

        // Loading state
        dropdown.innerHTML = `
            <div class="p-3 text-center text-muted small">
                <i class="fas fa-spinner fa-spin me-2"></i>
                Searching cookies...
            </div>
        `;

        dropdown.style.display = 'block';

        try {

            const response = await fetch(
                `ajax-handler.php?action=search&q=${encodeURIComponent(query)}`,
                {
                    signal: controller.signal,
                    headers: {
                        'X-Requested-With': 'XMLHttpRequest'
                    }
                }
            );

            if (!response.ok) {
                throw new Error('Search request failed');
            }

            const data = await response.json();

            // Prevent old search response from overwriting new search
            if (input.value.trim() !== query) return;

            renderSearchResults(data, query, dropdown);

        } catch (error) {

            if (error.name === 'AbortError') return;

            dropdown.innerHTML = `
                <div class="p-3 text-center text-danger small">
                    <i class="fas fa-circle-exclamation me-1"></i>
                    Search failed. Please try again.
                </div>
            `;

            dropdown.style.display = 'block';
        }
    }

    function renderSearchResults(data, query, dropdown) {

        const products = data.products || [];

        if (
            data.status === 'success' &&
            Array.isArray(products) &&
            products.length > 0
        ) {

            dropdown.innerHTML = products.map((product, index) => {

                const name = product.name || 'Unnamed Product';
                const image = product.image || 'default.jpg';

                const price = parseFloat(product.price || 0).toFixed(2);

                return `
                    <a 
                        href="product-details.php?id=${encodeURIComponent(product.id)}"
                        class="search-result-item list-group-item list-group-item-action d-flex align-items-center p-3 border-bottom"
                        data-index="${index}"
                        role="option"
                        style="cursor:pointer; transition:0.2s;"
                    >

                        <img 
                            src="uploads/${escapeHTML(image)}"
                            alt="${escapeHTML(name)}"
                            style="
                                width:50px;
                                height:50px;
                                object-fit:cover;
                                flex-shrink:0;
                            "
                            class="me-3 rounded border"
                            onerror="this.src='https://via.placeholder.com/50?text=Cookie';"
                        >

                        <div class="overflow-hidden flex-grow-1">

                            <div class="fw-bold text-dark text-truncate mb-1">
                                ${highlightMatch(name, query)}
                            </div>

                            <small class="text-gold fw-bold">
                                $${price}
                            </small>

                        </div>

                        <i class="fas fa-chevron-right text-muted ms-2 small"></i>

                    </a>
                `;

            }).join('');

            dropdown.style.display = 'block';

        } else {

            dropdown.innerHTML = `
                <div class="p-4 text-center small text-muted">

                    <i class="fas fa-cookie-bite fs-4 mb-2 d-block"></i>

                    <strong>No products found</strong>

                    <div class="mt-1">
                        Try another product or cookie name.
                    </div>

                </div>
            `;

            dropdown.style.display = 'block';
        }
    }

    function updateSearchFocus(items, index) {

        items.forEach((item, i) => {

            if (i === index) {

                item.classList.add('search-focused');

                item.style.background = '#fff7e6';

                item.scrollIntoView({
                    block: 'nearest'
                });

            } else {

                item.classList.remove('search-focused');

                item.style.background = '';
            }

        });
    }

    function initializeAdvancedSearch() {

        // ALL SEARCH INPUTS ON WEBSITE
        const searchInputs = document.querySelectorAll(`
            #ajax-search,
            #header-search-input,
            input[name="search"],
            .search-bar input,
            .catalog-search input,
            .search-input
        `);

        searchInputs.forEach(input => {

            let debounceTimer = null;

            const dropdown = getDropdown(input);

            /* INSTANT SEARCH ON EVERY LETTER */
            input.addEventListener('input', function () {

                clearTimeout(debounceTimer);

                const query = this.value.trim();

                // Hide only when input is completely empty
                if (!query) {

                    if (dropdown) {
                        dropdown.style.display = 'none';
                    }

                    return;
                }

                // Search every letter / word
                debounceTimer = setTimeout(() => {

                    executeSearch(
                        query,
                        input,
                        dropdown
                    );

                }, DEBOUNCE_DELAY);

            });


            /* KEYBOARD NAVIGATION */
            input.addEventListener('keydown', function (event) {

                if (
                    !dropdown ||
                    dropdown.style.display === 'none'
                ) return;

                const items = dropdown.querySelectorAll(
                    '.search-result-item'
                );

                if (!items.length) return;

                let currentIndex = Array.from(items).findIndex(item =>
                    item.classList.contains('search-focused')
                );


                // Arrow Down
                if (event.key === 'ArrowDown') {

                    event.preventDefault();

                    currentIndex =
                        currentIndex < items.length - 1
                            ? currentIndex + 1
                            : 0;

                    updateSearchFocus(
                        items,
                        currentIndex
                    );
                }


                // Arrow Up
                else if (event.key === 'ArrowUp') {

                    event.preventDefault();

                    currentIndex =
                        currentIndex > 0
                            ? currentIndex - 1
                            : items.length - 1;

                    updateSearchFocus(
                        items,
                        currentIndex
                    );
                }


                // Enter
                else if (
                    event.key === 'Enter' &&
                    currentIndex >= 0
                ) {

                    event.preventDefault();

                    items[currentIndex].click();
                }


                // Escape
                else if (event.key === 'Escape') {

                    dropdown.style.display = 'none';

                    input.blur();
                }

            });


            /* SHOW EXISTING RESULTS ON FOCUS */
            input.addEventListener('focus', function () {

                const query = this.value.trim();

                if (
                    query &&
                    dropdown &&
                    dropdown.innerHTML.trim()
                ) {

                    dropdown.style.display = 'block';
                }

            });

        });
    }


    /* CLOSE SEARCH DROPDOWN WHEN CLICKING OUTSIDE */
    document.addEventListener('click', function (event) {

        const clickedInsideSearch =
            event.target.closest(
                '#ajax-search, #header-search-input, input[name="search"], .search-bar, .catalog-search, .search-input, .search-dropdown, #search-results'
            );

        if (!clickedInsideSearch) {

            document
                .querySelectorAll(
                    '.search-dropdown, #search-results'
                )
                .forEach(dropdown => {

                    dropdown.style.display = 'none';

                });
        }

    });


    // Start Advanced Search
    initializeAdvancedSearch();


    /* =========================================
       2. QUANTITY SELECTOR CONTROLS
       ========================================= */

    const qtyInputs =
        document.querySelectorAll('.qty-input');

    qtyInputs.forEach(input => {

        const decBtn =
            input.previousElementSibling;

        const incBtn =
            input.nextElementSibling;


        if (
            decBtn &&
            decBtn.classList.contains('qty-btn-minus')
        ) {

            decBtn.addEventListener('click', () => {

                let currentVal =
                    parseInt(input.value) || 1;

                if (currentVal > 1) {

                    input.value =
                        currentVal - 1;

                    input.dispatchEvent(
                        new Event('change')
                    );
                }

            });

        }


        if (
            incBtn &&
            incBtn.classList.contains('qty-btn-plus')
        ) {

            incBtn.addEventListener('click', () => {

                let currentVal =
                    parseInt(input.value) || 1;

                let maxVal =
                    parseInt(
                        input.getAttribute('max')
                    ) || 99;


                if (currentVal < maxVal) {

                    input.value =
                        currentVal + 1;

                    input.dispatchEvent(
                        new Event('change')
                    );
                }

            });

        }

    });

});


/* =========================================
   3. GLOBAL TOAST NOTIFICATIONS
   ========================================= */

function showToast(message, type = 'success') {

    let container =
        document.getElementById('toast-container');

    if (!container) {

        container =
            document.createElement('div');

        container.id =
            'toast-container';

        document.body.appendChild(container);
    }


    const toast =
        document.createElement('div');

    const isSuccess =
        type === 'success';


    toast.className =
        `toast custom-toast text-white ${
            isSuccess
                ? 'bg-brand-brown'
                : 'bg-danger'
        } border-0 show p-2 mb-2`;


    toast.setAttribute(
        'role',
        'alert'
    );

    toast.setAttribute(
        'aria-live',
        'assertive'
    );


    toast.innerHTML = `

        <div class="d-flex align-items-center justify-content-between">

            <div class="toast-body small fw-semibold d-flex align-items-center">

                <i class="fas ${
                    isSuccess
                        ? 'fa-circle-check text-warning'
                        : 'fa-circle-exclamation text-white'
                } me-2 fs-6"></i>

                <span>${message}</span>

            </div>

            <button
                type="button"
                class="btn-close btn-close-white ms-2 me-1"
                onclick="this.closest('.toast').remove()">
            </button>

        </div>

    `;


    container.appendChild(toast);


    setTimeout(() => {

        toast.classList.remove('show');

        setTimeout(
            () => toast.remove(),
            300
        );

    }, 3500);

}


/* =========================================
   4. GLOBAL ADD TO CART FUNCTION
   ========================================= */

async function addToCart(
    productId,
    qty = 1
) {

    if (
        !productId ||
        productId <= 0
    ) {

        showToast(
            'Invalid product selected.',
            'error'
        );

        return;
    }


    let formData =
        new FormData();


    formData.append(
        'action',
        'add_to_cart'
    );

    formData.append(
        'product_id',
        productId
    );

    formData.append(
        'quantity',
        qty
    );


    try {

        let response =
            await fetch(
                'ajax-handler.php',
                {
                    method: 'POST',
                    body: formData
                }
            );


        if (!response.ok) {

            throw new Error(
                'Server response error'
            );
        }


        let result =
            await response.json();


        if (
            result.status === 'success'
        ) {

            document
                .querySelectorAll(
                    '.cart-count-badge'
                )
                .forEach(el => {

                    el.textContent =
                        result.cart_count;

                });


            showToast(
                result.message ||
                'Added to your bag successfully!',
                'success'
            );

        } else {

            showToast(
                result.message ||
                'Could not add item to bag.',
                'error'
            );
        }

    } catch (error) {

        showToast(
            'Failed to update shopping bag. Please try again.',
            'error'
        );
    }
}