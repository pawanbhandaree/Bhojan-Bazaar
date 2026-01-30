 // Modal functionality for Raw Materials
        const rawModal = document.getElementById('restockRawModal');
        const rawModalIdField = document.getElementById('modalRawInventoryId');
        const rawModalItemName = document.getElementById('modalRawItemName');
        const rawCurrentStockField = document.getElementById('raw_current_stock');
        const rawNewMinLevelField = document.getElementById('raw_new_min_level');
        const rawRestockAmountField = document.getElementById('raw_restock_amount');

        function openRawModal(id, name, quantity, minLevel) {
            rawModal.style.display = 'block';
            rawModalIdField.value = id;
            rawModalItemName.textContent = name;
            rawCurrentStockField.value = quantity;
            rawNewMinLevelField.value = minLevel;
            rawRestockAmountField.value = '0.00';
        }

        function closeRawModal() {
            rawModal.style.display = 'none';
        }

        // Close the modal if the user clicks outside of it
        window.onclick = function(event) {
            if (event.target == rawModal) {
                closeRawModal();
            }
        }
        
        // Auto-hide messages after 5 seconds
        document.addEventListener('DOMContentLoaded', function() {
            const messageContainer = document.querySelector('.message-container');
            if (messageContainer) {
                setTimeout(() => {
                    messageContainer.style.opacity = '0';
                    messageContainer.style.maxHeight = '0';
                    messageContainer.style.padding = '0 20px';
                    messageContainer.style.marginBottom = '0';
                }, 5000);
            }
        });