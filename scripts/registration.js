const form = document.getElementById('registerForm');
const roleSelect = document.getElementById('role');
const staffFields = document.getElementById('staff-fields');
const adminKeyField = document.getElementById('admin-key-field');
const clearButton = document.getElementById('clearButton');

// Reset form completely when reloading the page
window.addEventListener('load', () => {
    form.reset();
    document.querySelectorAll('.error-message').forEach(e => e.textContent = '');
    document.querySelectorAll('.form-group').forEach(g => g.classList.remove('invalid'));
    updateFormFields();
    // Add password toggle to registration form
    const regPassword = document.getElementById('password');
    if (regPassword) {
        createPasswordToggle(regPassword, true);
    }
});

const errorMap = {
    'firstname': 'fnameError',
    'lastname': 'lnameError',
    'username': 'userError',
    'password': 'passError',
    'phone': 'phoneError',
    'address': 'addrError',
    'secret_key': 'keyError'
};

function setError(inputElement, message) {
    const errorElement = document.getElementById(errorMap[inputElement.id]);
    inputElement.closest('.form-group').classList.add('invalid');
    errorElement.textContent = message;
}

function clearError(inputElement) {
    const errorElement = document.getElementById(errorMap[inputElement.id]);
    inputElement.closest('.form-group').classList.remove('invalid');
    errorElement.textContent = '';
}

function createPasswordToggle(passwordInput, isRegistration = false) {
    // Create wrapper for password input
    const passwordGroup = passwordInput.closest('.form-group');
    
    // Check if wrapper already exists
    let wrapper = passwordGroup.querySelector('.password-input-wrapper');
    if (!wrapper) {
        wrapper = document.createElement('div');
        wrapper.className = 'password-input-wrapper';
        passwordInput.parentNode.insertBefore(wrapper, passwordInput);
        wrapper.appendChild(passwordInput);
    }
    
    // Check if toggle already exists
    let toggle = wrapper.querySelector('.password-toggle');
    if (!toggle) {
        // Create password toggle button
        toggle = document.createElement('button');
        toggle.className = 'password-toggle';
        toggle.setAttribute('type', 'button');
        toggle.setAttribute('aria-label', 'Toggle password visibility');
        toggle.setAttribute('tabindex', '-1');
        
        // Simple emojis
        const eyeEmoji = '👁️';  // Eye emoji for hidden password
        const eyeSlashEmoji = '👁️‍🗨️';  // Eye with speech bubble emoji for visible password
        
        toggle.innerHTML = eyeEmoji;
        
        wrapper.appendChild(toggle);
        
        // Add click event listener
        toggle.addEventListener('click', (e) => {
            e.preventDefault();
            const type = passwordInput.getAttribute('type') === 'password' ? 'text' : 'password';
            passwordInput.setAttribute('type', type);
            
            // Update emoji
            toggle.innerHTML = type === 'password' ? eyeEmoji : eyeSlashEmoji;
            
            // Focus back on password field
            passwordInput.focus();
        });
    }
}

function updateFormFields() {
    const currentRole = roleSelect.value;
    if (currentRole === 'admin') {
        adminKeyField.style.display = 'block';
        staffFields.style.display = 'none';
    } else {
        adminKeyField.style.display = 'none';
        staffFields.style.display = 'block';
    }
}

// Validation
function validateAllFields() {
    let valid = true;
    document.querySelectorAll('input').forEach(clearError);

    const fname = document.getElementById('firstname');
    const lname = document.getElementById('lastname');
    const username = document.getElementById('username');
    const password = document.getElementById('password');
    const role = document.getElementById('role').value;
    const phone = document.getElementById('phone');
    const address = document.getElementById('address');
    const secretKey = document.getElementById('secret_key');

    // Patterns - ONLY UPDATED PHONE PATTERN
    const namePattern = /^[A-Za-z\s]{2,}$/;
    const usernamePattern = /^[a-zA-Z0-9_]{4,20}$/;
    const passwordPattern = /^(?=.*[A-Z])(?=.*\d)(?=.*[@$!%*?&])[A-Za-z\d@$!%*?&]{6,12}$/;
    const phonePattern = /^[0-9]{10}$/; // UPDATED: Exactly 10 digits

    // First Name (UNCHANGED)
    if (fname.value.trim() === '') {
        setError(fname, "First name is required.");
        valid = false;
    } else if (!namePattern.test(fname.value.trim())) {
        setError(fname, "Enter a valid first name (letters only).");
        valid = false;
    }

    // Last Name (UNCHANGED)
    if (lname.value.trim() === '') {
        setError(lname, "Last name is required.");
        valid = false;
    } else if (!namePattern.test(lname.value.trim())) {
        setError(lname, "Enter a valid last name (letters only).");
        valid = false;
    }

    // USERNAME (UNCHANGED)
    if (username.value.trim() === '') {
        setError(username, "Username is required.");
        valid = false;
    } else if (username.value.length < 4) {
        setError(username, "Username must be at least 4 characters.");
        valid = false;
    } else if (username.value.length > 20) {
        setError(username, "Username cannot exceed 20 characters.");
        valid = false;
    } else if (!/^[a-zA-Z0-9_]+$/.test(username.value)) {
        setError(username, "Only letters, numbers, and underscore (_) allowed.");
        valid = false;
    } else if (!/^[a-zA-Z]/.test(username.value)) {
        setError(username, "Username must start with a letter.");
        valid = false;
    }

    // PASSWORD (UNCHANGED)
    if (password.value.trim() === '') {
        setError(password, "Password is required.");
        valid = false;
    } else if (password.value.length < 6) {
        setError(password, "Password must be at least 6 characters.");
        valid = false;
    } else if (password.value.length > 12) {
        setError(password, "Password cannot exceed 12 characters.");
        valid = false;
    } else if (!/[A-Z]/.test(password.value)) {
        setError(password, "At least one uppercase letter (A-Z) required.");
        valid = false;
    } else if (!/\d/.test(password.value)) {
        setError(password, "At least one number (0-9) required.");
        valid = false;
    } else if (!/[@$!%*?&]/.test(password.value)) {
        setError(password, "At least one special character (@$!%*?&) required.");
        valid = false;
    } else if (!/^[A-Za-z\d@$!%*?&]+$/.test(password.value)) {
        setError(password, "Only letters, numbers and @$!%*?& symbols allowed.");
        valid = false;
    }

    // Staff / Customer - UPDATED PHONE VALIDATION
    if (role === 'staff' || role === 'customer') {
        if (phone.value.trim() === '') {
            setError(phone, "Phone number is required.");
            valid = false;
        } else if (!phonePattern.test(phone.value.trim())) {
            setError(phone, "Phone number must be exactly 10 digits."); // UPDATED MESSAGE
            valid = false;
        }

        if (address.value.trim() === '') {
            setError(address, "Address is required.");
            valid = false;
        } else if (address.value.trim().length < 5) {
            setError(address, "Address must be at least 5 characters.");
            valid = false;
        }
    }

    // Admin (UNCHANGED)
    if (role === 'admin') {
        if (secretKey.value.trim() === '') {
            setError(secretKey, "Secret Admin Key is required.");
            valid = false;
        } else if (secretKey.value.trim().length < 10) {
            setError(secretKey, "Invalid Admin Key length.");
            valid = false;
        }
    }

    return valid;
}

// Real-time validation for phone number
document.getElementById('phone').addEventListener('input', function() {
    const phone = this.value.replace(/\D/g, ''); // Remove non-digits
    
    // Auto-format to show only digits
    if (phone !== this.value) {
        this.value = phone;
    }
    
    // Clear error if exactly 10 digits
    if (/^[0-9]{10}$/.test(phone)) {
        clearError(this);
    }
});

// Real-time validation for username and password
document.getElementById('username').addEventListener('input', function() {
    const username = this.value;
    
    if (username.length >= 4 && 
        username.length <= 20 && 
        /^[a-zA-Z]/.test(username) && 
        /^[a-zA-Z0-9_]+$/.test(username)) {
        clearError(this);
    }
});

document.getElementById('password').addEventListener('input', function() {
    const password = this.value;
    
    if (password.length >= 6 && 
        password.length <= 12 && 
        /[A-Z]/.test(password) && 
        /\d/.test(password) && 
        /[@$!%*?&]/.test(password) &&
        /^[A-Za-z\d@$!%*?&]+$/.test(password)) {
        clearError(this);
    }
});

// Clear errors on input (for all fields)
document.querySelectorAll('input').forEach(input => {
    input.addEventListener('input', function() {
        clearError(this);
    });
});

// Events
roleSelect.addEventListener('change', updateFormFields);

clearButton.addEventListener('click', () => {
    form.reset();
    document.querySelectorAll('.error-message').forEach(e => e.textContent = '');
    document.querySelectorAll('.form-group').forEach(g => g.classList.remove('invalid'));
    updateFormFields();
});

form.addEventListener('submit', function (e) {
    if (!validateAllFields()) {
        e.preventDefault();
        document.querySelector('.form-group.invalid input')?.focus();
    }
});

// Initialize password toggle on page load
document.addEventListener('DOMContentLoaded', () => {
    const regPassword = document.getElementById('password');
    if (regPassword) {
        createPasswordToggle(regPassword, true);
    }
});