document.addEventListener('DOMContentLoaded', function() {
    // ===== HAMBURGER MENU FOR MOBILE =====
    const setupHamburgerMenu = () => {
        const navbar = document.querySelector('.navbar ul');
        const toggleBtn = document.createElement('button');
        toggleBtn.className = 'navbar-toggle';
        toggleBtn.innerHTML = '☰';
        toggleBtn.style.display = 'none';
        toggleBtn.setAttribute('aria-label', 'Toggle navigation menu');
        
        // Add toggle button to navbar
        const navbarContainer = document.querySelector('.navbar');
        if (navbarContainer) {
            navbarContainer.prepend(toggleBtn);
            
            // Toggle menu visibility
            toggleBtn.addEventListener('click', function(e) {
                e.stopPropagation();
                navbar.classList.toggle('show');
                this.innerHTML = navbar.classList.contains('show') ? '✕' : '☰';
            });
            
            // Close menu when clicking outside
            document.addEventListener('click', function(e) {
                if (window.innerWidth <= 768 && 
                    navbar && navbar.classList.contains('show') && 
                    !navbar.contains(e.target) && 
                    !toggleBtn.contains(e.target)) {
                    navbar.classList.remove('show');
                    toggleBtn.innerHTML = '☰';
                }
            });
            
            // Close menu when clicking a link (mobile)
            navbar.querySelectorAll('a').forEach(link => {
                link.addEventListener('click', () => {
                    if (window.innerWidth <= 768) {
                        navbar.classList.remove('show');
                        toggleBtn.innerHTML = '☰';
                    }
                });
            });
            
            // Show/hide toggle button based on screen size
            const checkScreenSize = () => {
                if (window.innerWidth <= 768) {
                    toggleBtn.style.display = 'block';
                    if (!navbar.classList.contains('show')) {
                        navbar.classList.remove('show');
                    }
                } else {
                    toggleBtn.style.display = 'none';
                    navbar.classList.add('show');
                }
            };
            
            checkScreenSize();
            window.addEventListener('resize', checkScreenSize);
            
            // Close menu on Escape key
            document.addEventListener('keydown', (e) => {
                if (e.key === 'Escape' && navbar.classList.contains('show')) {
                    navbar.classList.remove('show');
                    toggleBtn.innerHTML = '☰';
                }
            });
        }
    };
    
    // ===== TAB NAVIGATION =====
    const setupTabNavigation = () => {
        // Main tabs (Dine-in, Delivery, etc.)
        const tabLinks = document.querySelectorAll('.tab-link');
        const tabContents = document.querySelectorAll('.tab-content');
        
        tabLinks.forEach(link => {
            link.addEventListener('click', function(e) {
                e.preventDefault();
                
                // Remove active class from all tabs
                tabLinks.forEach(l => l.classList.remove('active'));
                tabContents.forEach(c => c.classList.remove('active'));
                
                // Add active class to clicked tab
                this.classList.add('active');
                const targetTab = this.getAttribute('data-tab');
                const targetElement = document.getElementById(targetTab);
                
                if (targetElement) {
                    targetElement.classList.add('active');
                    // Smooth scroll to tab
                    targetElement.scrollIntoView({ behavior: 'smooth', block: 'start' });
                }
                
                // Update URL hash
                window.location.hash = targetTab;
                
                // Close mobile menu if open
                if (window.innerWidth <= 768) {
                    const navbar = document.querySelector('.navbar ul');
                    const toggleBtn = document.querySelector('.navbar-toggle');
                    if (navbar && navbar.classList.contains('show')) {
                        navbar.classList.remove('show');
                        if (toggleBtn) toggleBtn.innerHTML = '☰';
                    }
                }
            });
        });
        
        // Top section tabs (Messages, Feedback, etc.)
        const topTabs = document.querySelectorAll('.top-tab');
        const topTabContents = document.querySelectorAll('.top-tab-content');
        
        topTabs.forEach(tab => {
            tab.addEventListener('click', function() {
                // Remove active class from all top tabs
                topTabs.forEach(t => t.classList.remove('active'));
                topTabContents.forEach(c => c.classList.remove('active'));
                
                // Add active class to clicked tab
                this.classList.add('active');
                const targetTab = this.getAttribute('data-top-tab');
                const targetElement = document.getElementById(targetTab);
                
                if (targetElement) {
                    targetElement.classList.add('active');
                }
            });
        });
        
        // Check URL hash on page load
        const hash = window.location.hash;
        if (hash) {
            const targetTab = document.querySelector(`.tab-link[data-tab="${hash}"]`);
            if (targetTab) {
                targetTab.click();
            }
        }
    };
    
    // ===== QUANTITY CONTROLS =====
    const setupQuantityControls = () => {
        // Global object to track order items for each form
        window.orderItems = {
            'dinein': {},  // For dine-in form
            'delivery': {}  // For delivery form
        };
        
        // Initialize order summaries
        updateOrderSummary('dinein');
        updateOrderSummary('delivery');
        
        // Function to update quantity for an item
        const updateQuantity = (itemId, delta, formType = 'dinein') => {
            const inputId = formType === 'delivery' ? `delivery-input-${itemId}` : `input-${itemId}`;
            const input = document.getElementById(inputId);
            if (!input) return;
            
            let currentValue = parseInt(input.value) || 0;
            let newValue = currentValue + delta;
            
            // Ensure value stays within bounds
            if (newValue < 0) newValue = 0;
            if (newValue > 99) newValue = 99;
            
            input.value = newValue;
            
            // Update order items tracking
            if (newValue > 0) {
                window.orderItems[formType][itemId] = {
                    quantity: newValue,
                    price: parseFloat(input.getAttribute('data-item-price')) || 0,
                    name: input.getAttribute('data-item-name') || ''
                };
            } else {
                delete window.orderItems[formType][itemId];
            }
            
            // Update UI
            updateItemBadge(itemId, newValue, formType);
            updateOrderSummary(formType);
            
            // Show/hide order summary
            const orderSummary = formType === 'delivery' 
                ? document.getElementById('delivery-order-summary')
                : document.getElementById('dinein-order-summary');
            const hasItems = Object.keys(window.orderItems[formType]).length > 0;
            if (orderSummary) {
                orderSummary.style.display = hasItems ? 'block' : 'none';
            }
            
            // Show total items count in header
            const totalItemsElement = formType === 'delivery'
                ? document.getElementById('total-items-delivery')
                : document.getElementById('total-items-dinein');
            if (totalItemsElement) {
                const totalItems = Object.values(window.orderItems[formType]).reduce((sum, item) => sum + item.quantity, 0);
                totalItemsElement.textContent = totalItems;
                totalItemsElement.style.display = totalItems > 0 ? 'inline-flex' : 'none';
            }
        };
        
        // Function to update item badge
        const updateItemBadge = (itemId, quantity, formType) => {
            const badgeId = formType === 'delivery' ? `delivery-badge-${itemId}` : `badge-${itemId}`;
            const badge = document.getElementById(badgeId);
            
            if (badge) {
                badge.textContent = quantity;
                badge.style.display = quantity > 0 ? 'inline-flex' : 'none';
            }
        };
        
        // Function to show item status
        const showItemStatus = (itemId, formType) => {
            const statusId = formType === 'delivery' ? `delivery-status-${itemId}` : `status-${itemId}`;
            const status = document.getElementById(statusId);
            
            if (status) {
                status.style.display = 'block';
                setTimeout(() => {
                    status.style.display = 'none';
                }, 1500);
            }
        };
        
        // Add event listeners to all plus/minus buttons
        document.querySelectorAll('.quantity-btn').forEach(btn => {
            btn.addEventListener('click', function() {
                const itemId = this.getAttribute('data-item-id');
                let formType = this.getAttribute('data-form');
                
                // Determine form type if not specified
                if (!formType) {
                    const form = this.closest('form');
                    if (form && form.id.includes('delivery')) {
                        formType = 'delivery';
                    } else {
                        formType = 'dinein';
                    }
                }
                
                const isPlus = this.classList.contains('plus-btn');
                const delta = isPlus ? 1 : -1;
                
                updateQuantity(itemId, delta, formType);
                
                // Add animation to button
                this.classList.add('pulse-animation');
                setTimeout(() => this.classList.remove('pulse-animation'), 300);
            });
        });
        
        // Add event listeners to "Add to Order" buttons
        document.querySelectorAll('.add-to-order-btn').forEach(btn => {
            btn.addEventListener('click', function() {
                const itemId = this.getAttribute('data-item-id');
                let formType = this.getAttribute('data-form');
                
                // Determine form type if not specified
                if (!formType) {
                    const form = this.closest('form');
                    if (form && form.id.includes('delivery')) {
                        formType = 'delivery';
                    } else {
                        formType = 'dinein';
                    }
                }
                
                const inputId = formType === 'delivery' ? `delivery-input-${itemId}` : `input-${itemId}`;
                const input = document.getElementById(inputId);
                
                if (input) {
                    const quantity = parseInt(input.value) || 0;
                    if (quantity > 0) {
                        updateQuantity(itemId, 0, formType); // Update with current value
                        showItemStatus(itemId, formType);
                        
                        // Add success animation
                        this.classList.add('bounce-animation');
                        setTimeout(() => this.classList.remove('bounce-animation'), 600);
                    }
                }
            });
        });
        
        // Update quantity when input changes manually
        document.querySelectorAll('.quantity-input').forEach(input => {
            input.addEventListener('change', function() {
                const itemId = this.getAttribute('data-item-id');
                const form = this.closest('form');
                let formType = 'dinein';
                
                if (form && form.id.includes('delivery')) {
                    formType = 'delivery';
                }
                
                let value = parseInt(this.value) || 0;
                
                if (value < 0) value = 0;
                if (value > 99) value = 99;
                this.value = value;
                
                updateQuantity(itemId, 0, formType); // Update with current value
            });
        });
        
        // Initialize existing quantities from page load
        document.querySelectorAll('.quantity-input').forEach(input => {
            const value = parseInt(input.value) || 0;
            if (value > 0) {
                const itemId = input.getAttribute('data-item-id');
                const form = input.closest('form');
                let formType = 'dinein';
                
                if (form && form.id.includes('delivery')) {
                    formType = 'delivery';
                }
                
                updateQuantity(itemId, 0, formType);
            }
        });
    };
    
    // ===== ORDER SUMMARY =====
    const updateOrderSummary = (formType) => {
        const items = window.orderItems[formType] || {};
        const summaryItemsId = formType === 'delivery' ? 'delivery-summary-items' : 'dinein-summary-items';
        const totalItemsId = formType === 'delivery' ? 'delivery-total-items' : 'dinein-total-items';
        const totalAmountId = formType === 'delivery' ? 'delivery-total-amount' : 'dinein-total-amount';
        
        const summaryItems = document.getElementById(summaryItemsId);
        const totalItemsElement = document.getElementById(totalItemsId);
        const totalAmountElement = document.getElementById(totalAmountId);
        
        if (!summaryItems || !totalItemsElement || !totalAmountElement) return;
        
        // Clear existing summary
        summaryItems.innerHTML = '';
        
        let totalItems = 0;
        let totalAmount = 0;
        
        // Build summary items
        Object.entries(items).forEach(([itemId, itemData]) => {
            if (itemData.quantity <= 0) return;
            
            const itemName = itemData.name || `Item ${itemId}`;
            const itemPrice = itemData.price || 0;
            const itemTotal = itemPrice * itemData.quantity;
            
            totalItems += itemData.quantity;
            totalAmount += itemTotal;
            
            const itemElement = document.createElement('div');
            itemElement.className = 'summary-item-row';
            itemElement.innerHTML = `
                <span>${itemName} × ${itemData.quantity}</span>
                <span>Rs. ${itemTotal.toFixed(2)}</span>
            `;
            summaryItems.appendChild(itemElement);
        });
        
        // Update totals
        totalItemsElement.textContent = totalItems;
        totalAmountElement.textContent = `Rs. ${totalAmount.toFixed(2)}`;
        
        // Update header total items count
        const totalItemsHeader = formType === 'delivery'
            ? document.getElementById('total-items-delivery')
            : document.getElementById('total-items-dinein');
            
        if (totalItemsHeader) {
            totalItemsHeader.textContent = totalItems;
            totalItemsHeader.style.display = totalItems > 0 ? 'inline-flex' : 'none';
        }
    };
    
    // ===== FORM SUBMISSION & VALIDATION =====
    const setupFormSubmission = () => {
        // Handle dine-in form submission
        const dineinForm = document.getElementById('dinein-order-form');
        if (dineinForm) {
            dineinForm.addEventListener('submit', function(e) {
                if (!validateOrderForm('dinein')) {
                    e.preventDefault();
                    showFormError(this, 'Please select at least one menu item and a table.');
                }
            });
        }
        
        // Handle delivery form submission
        const deliveryForm = document.getElementById('delivery-order-form');
        if (deliveryForm) {
            deliveryForm.addEventListener('submit', function(e) {
                if (!validateOrderForm('delivery')) {
                    e.preventDefault();
                    showFormError(this, 'Please select at least one menu item and provide a delivery address.');
                }
            });
        }
        
        // Handle reservation form submission
        const reservationForm = document.querySelector('.reservation-form');
        if (reservationForm) {
            reservationForm.addEventListener('submit', function(e) {
                if (!validateReservationForm()) {
                    e.preventDefault();
                    showFormError(this, 'Please fill in all required fields correctly.');
                }
            });
        }
        
        // Handle feedback form submission
        const feedbackForm = document.querySelector('.feedback-form');
        if (feedbackForm) {
            feedbackForm.addEventListener('submit', function(e) {
                const textarea = this.querySelector('textarea');
                if (textarea && textarea.value.trim().length === 0) {
                    e.preventDefault();
                    showFormError(this, 'Please enter your feedback message.');
                }
            });
        }
        
        // Handle filter form submission - preserve tab state
        const filterForms = document.querySelectorAll('.filter-form');
        filterForms.forEach(form => {
            form.addEventListener('submit', function() {
                const tabInput = this.querySelector('input[name="tab"]');
                if (!tabInput) {
                    // Add hidden input to remember which tab we're on
                    const activeTab = document.querySelector('.tab-content.active');
                    if (activeTab) {
                        const tabId = activeTab.id;
                        const hiddenInput = document.createElement('input');
                        hiddenInput.type = 'hidden';
                        hiddenInput.name = 'tab';
                        hiddenInput.value = tabId;
                        this.appendChild(hiddenInput);
                    }
                }
            });
        });
    };
    
    const validateOrderForm = (formType) => {
        const items = window.orderItems[formType] || {};
        
        // Check if at least one item is selected
        const hasItems = Object.keys(items).length > 0;
        if (!hasItems) return false;
        
        // Check form-specific requirements
        if (formType === 'dinein') {
            const tableSelect = document.getElementById('table_id_dinein');
            if (!tableSelect || !tableSelect.value) return false;
        } else if (formType === 'delivery') {
            const addressField = document.getElementById('delivery_address');
            if (!addressField || addressField.value.trim().length === 0) return false;
        }
        
        return true;
    };
    
    const validateReservationForm = () => {
        const dateField = document.getElementById('reservation_date');
        const timeField = document.getElementById('start_time');
        const partySizeField = document.getElementById('party_size');
        const tableSelect = document.getElementById('table_id');
        
        if (!dateField || !dateField.value) return false;
        if (!timeField || !timeField.value) return false;
        if (!partySizeField || !partySizeField.value || parseInt(partySizeField.value) <= 0) return false;
        if (!tableSelect || !tableSelect.value) return false;
        
        // Check if date is not in the past
        const selectedDate = new Date(dateField.value);
        const today = new Date();
        today.setHours(0, 0, 0, 0);
        
        if (selectedDate < today) return false;
        
        return true;
    };
    
    const showFormError = (formElement, message) => {
        // Remove any existing error messages
        const existingError = formElement.nextElementSibling;
        if (existingError && existingError.classList.contains('form-error-message')) {
            existingError.remove();
        }
        
        // Create error message element
        const errorElement = document.createElement('div');
        errorElement.className = 'form-error-message message-container error';
        errorElement.style.marginTop = '1rem';
        errorElement.style.marginBottom = '1rem';
        errorElement.innerHTML = `<p>${message}</p>`;
        
        // Insert after the form
        formElement.parentNode.insertBefore(errorElement, formElement.nextSibling);
        
        // Scroll to error message
        errorElement.scrollIntoView({ behavior: 'smooth', block: 'center' });
        
        // Remove error after 5 seconds
        setTimeout(() => {
            if (errorElement.parentNode) {
                errorElement.remove();
            }
        }, 5000);
    };
    
    // ===== AUTO-SCROLL TO MESSAGES =====
    const scrollToMessage = () => {
        const messageContainer = document.querySelector('.message-container');
        if (messageContainer) {
            setTimeout(() => {
                messageContainer.scrollIntoView({ behavior: 'smooth', block: 'center' });
            }, 500);
        }
    };
    
    // ===== DATE/TIME VALIDATION =====
    const setupDateTimeValidation = () => {
        const dateField = document.getElementById('reservation_date');
        if (dateField) {
            // Set minimum date to today
            const today = new Date().toISOString().split('T')[0];
            dateField.min = today;
            if (!dateField.value) {
                dateField.value = today;
            }
            
            dateField.addEventListener('change', function() {
                const selectedDate = new Date(this.value);
                const today = new Date();
                today.setHours(0, 0, 0, 0);
                
                if (selectedDate < today) {
                    this.value = today.toISOString().split('T')[0];
                    showFormError(this.closest('form'), 'Please select a future date.');
                }
            });
        }
        
        const timeField = document.getElementById('start_time');
        if (timeField && !timeField.value) {
            // Set default time to next hour
            const now = new Date();
            const nextHour = new Date(now.getTime() + 60 * 60 * 1000);
            const timeString = `${String(nextHour.getHours()).padStart(2, '0')}:${String(nextHour.getMinutes()).padStart(2, '0')}`;
            timeField.value = timeString;
        }
    };
    
    // ===== BEST CUSTOMER TAB =====
    const setupBestCustomerTab = () => {
        const bestCustomerTab = document.querySelector('.top-tab[data-top-tab="best-customer-tab"]');
        if (bestCustomerTab) {
            // Make sure the tab exists in the HTML
            const bestCustomerContent = document.getElementById('best-customer-tab');
            if (!bestCustomerContent) {
                console.warn('Best customer tab content not found in HTML');
                bestCustomerTab.style.display = 'none';
            }
        }
    };
    
    // ===== ENHANCE UI INTERACTIONS =====
    const enhanceUIInteractions = () => {
        // Add hover effects to cards
        document.querySelectorAll('.menu-item-card, .recommendation-card, .preference-card, .order-item').forEach(card => {
            card.addEventListener('mouseenter', function() {
                this.style.transform = 'translateY(-8px)';
                this.style.boxShadow = '0 15px 40px rgba(0, 0, 0, 0.12)';
            });
            
            card.addEventListener('mouseleave', function() {
                this.style.transform = 'translateY(0)';
                this.style.boxShadow = '0 8px 30px rgba(0, 0, 0, 0.08)';
            });
        });
        
        // Add click effects to buttons
        document.querySelectorAll('button:not(.navbar-toggle), .btn').forEach(button => {
            button.addEventListener('mousedown', function() {
                this.style.transform = 'scale(0.98)';
            });
            
            button.addEventListener('mouseup', function() {
                this.style.transform = '';
            });
            
            button.addEventListener('mouseleave', function() {
                this.style.transform = '';
            });
        });
        
        // Auto-hide success/error messages after 8 seconds
        setTimeout(() => {
            document.querySelectorAll('.message-container').forEach(msg => {
                msg.style.opacity = '0.7';
                setTimeout(() => {
                    if (msg.parentNode) {
                        msg.style.transition = 'opacity 0.5s ease';
                        msg.style.opacity = '0';
                        setTimeout(() => {
                            if (msg.parentNode) {
                                msg.remove();
                            }
                        }, 500);
                    }
                }, 3000);
            });
        }, 5000);
    };
    
    // ===== RESPONSIVE BEHAVIOR =====
    const setupResponsiveBehavior = () => {
        // Adjust grid columns on resize
        const adjustGridColumns = () => {
            const menuGrids = document.querySelectorAll('.menu-grid');
            const windowWidth = window.innerWidth;
            
            menuGrids.forEach(grid => {
                if (windowWidth < 768) {
                    grid.style.gridTemplateColumns = '1fr';
                } else if (windowWidth < 1200) {
                    grid.style.gridTemplateColumns = 'repeat(auto-fill, minmax(280px, 1fr))';
                } else {
                    grid.style.gridTemplateColumns = 'repeat(auto-fill, minmax(320px, 1fr))';
                }
            });
        };
        
        adjustGridColumns();
        window.addEventListener('resize', adjustGridColumns);
    };
    
    // ===== INITIALIZE EVERYTHING =====
    const init = () => {
        setupHamburgerMenu();
        setupTabNavigation();
        setupQuantityControls();
        setupFormSubmission();
        setupDateTimeValidation();
        setupBestCustomerTab();
        enhanceUIInteractions();
        setupResponsiveBehavior();
        scrollToMessage();
        
        // Check if we need to switch to a specific tab from URL
        const urlParams = new URLSearchParams(window.location.search);
        const tabParam = urlParams.get('tab');
        if (tabParam) {
            const tabLink = document.querySelector(`.tab-link[data-tab="${tabParam}"]`);
            if (tabLink) {
                tabLink.click();
            }
        }
        
        console.log('Customer dashboard initialized successfully!');
    };
    
    // Start the application
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
});

// Utility function for smooth scrolling
function smoothScrollTo(element, offset = 0) {
    const elementPosition = element.getBoundingClientRect().top;
    const offsetPosition = elementPosition + window.pageYOffset - offset;
    
    window.scrollTo({
        top: offsetPosition,
        behavior: 'smooth'
    });
}

// Utility function to debounce expensive operations
function debounce(func, wait) {
    let timeout;
    return function executedFunction(...args) {
        const later = () => {
            clearTimeout(timeout);
            func(...args);
        };
        clearTimeout(timeout);
        timeout = setTimeout(later, wait);
    };
}

// Update order summary calculation to include delivery charge
function updateOrderSummary(formType) {
    let totalItems = 0;
    let totalAmount = 0;
    const deliveryCharge = 200.00; // Fixed delivery charge for Birtamode
    
    // Select all quantity inputs for the specific form
    const inputs = document.querySelectorAll(`#${formType}-order-form .quantity-input`);
    
    inputs.forEach(input => {
        const quantity = parseInt(input.value) || 0;
        const price = parseFloat(input.dataset.itemPrice) || 0;
        
        if (quantity > 0) {
            totalItems += quantity;
            totalAmount += quantity * price;
        }
    });
    
    // Add delivery charge for delivery orders
    if (formType === 'delivery' && totalAmount > 0) {
        totalAmount += deliveryCharge;
    }
    
    // Update display
    const totalItemsElement = document.querySelector(`#${formType}-total-items`);
    const totalAmountElement = document.querySelector(`#${formType}-total-amount`);
    const summaryElement = document.querySelector(`#${formType}-order-summary`);
    
    if (totalItemsElement) totalItemsElement.textContent = totalItems;
    if (totalAmountElement) {
        if (formType === 'delivery' && totalAmount > deliveryCharge) {
            totalAmountElement.innerHTML = `Rs. ${(totalAmount - deliveryCharge).toFixed(2)} + Rs. ${deliveryCharge.toFixed(2)} (delivery) = Rs. ${totalAmount.toFixed(2)}`;
        } else {
            totalAmountElement.textContent = `Rs. ${totalAmount.toFixed(2)}`;
        }
    }
    
    // Show/hide summary
    if (summaryElement) {
        summaryElement.style.display = totalItems > 0 ? 'block' : 'none';
    }
    
    // Update the total items count in the header
    const totalItemsCountElement = document.querySelector(`#total-items-${formType}`);
    if (totalItemsCountElement) {
        totalItemsCountElement.textContent = totalItems;
        totalItemsCountElement.style.display = totalItems > 0 ? 'inline' : 'none';
    }
}
// Add CSS for animations
const style = document.createElement('style');
style.textContent = `
    .pulse-animation {
        animation: pulse 0.3s ease;
    }
    
    .bounce-animation {
        animation: bounce 0.6s ease;
    }
    
    @keyframes pulse {
        0% { transform: scale(1); }
        50% { transform: scale(1.1); }
        100% { transform: scale(1); }
    }
    
    @keyframes bounce {
        0%, 100% { transform: translateY(0); }
        50% { transform: translateY(-10px); }
    }
    
    .tooltip {
        position: absolute;
        background: #2D3047;
        color: white;
        padding: 8px 12px;
        border-radius: 6px;
        font-size: 0.9rem;
        z-index: 10000;
        white-space: nowrap;
        pointer-events: none;
        box-shadow: 0 4px 12px rgba(0,0,0,0.15);
    }
    
    .tooltip:after {
        content: '';
        position: absolute;
        top: 100%;
        left: 50%;
        margin-left: -5px;
        border-width: 5px;
        border-style: solid;
        border-color: #2D3047 transparent transparent transparent;
    }
`;
document.head.appendChild(style);

const paymentFilterBtns = document.querySelectorAll('.payment-filter-btn');
const paymentCards = document.querySelectorAll('.payment-card');

if (paymentFilterBtns.length > 0) {
    paymentFilterBtns.forEach(btn => {
        btn.addEventListener('click', () => {
            paymentFilterBtns.forEach(b => b.classList.remove('active'));
            btn.classList.add('active');
            
            const filterValue = btn.getAttribute('data-payment-filter');
            
            paymentCards.forEach(card => {
                const cardStatus = card.getAttribute('data-payment-status');
                if (filterValue === 'all') {
                    card.style.display = 'block';
                } else if (cardStatus === filterValue) {
                    card.style.display = 'block';
                } else {
                    card.style.display = 'none';
                }
            });
        });
    });
}

// ========== PAYMENT HISTORY TAB FILTER FUNCTIONALITY ==========
(function() {
    'use strict';
    
    function initPaymentFilters() {
        const paymentFilterBtns = document.querySelectorAll('.payment-filter-btn');
        const paymentCards = document.querySelectorAll('.payment-card');

        if (paymentFilterBtns.length === 0) return;

        paymentFilterBtns.forEach(btn => {
            btn.addEventListener('click', function() {
                paymentFilterBtns.forEach(b => b.classList.remove('active'));
                this.classList.add('active');
                
                const filterValue = this.getAttribute('data-payment-filter');
                
                paymentCards.forEach(card => {
                    const cardStatus = card.getAttribute('data-payment-status');
                    if (filterValue === 'all') {
                        card.style.display = 'block';
                    } else if (cardStatus === filterValue) {
                        card.style.display = 'block';
                    } else {
                        card.style.display = 'none';
                    }
                });
            });
        });
    }
    
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initPaymentFilters);
    } else {
        initPaymentFilters();
    }
})();