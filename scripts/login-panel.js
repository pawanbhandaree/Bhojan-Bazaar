const form = document.getElementById('loginForm');
const username = document.getElementById('username');
const password = document.getElementById('password');
const serverError = document.querySelector('.login-container .message.error');

function setError(input, message) {
    const errorEl = document.getElementById(input.id + 'Error');
    const group = input.closest('.form-group');
    errorEl.textContent = message;
    group.classList.add('invalid');
}

function clearError(input) {
    const errorEl = document.getElementById(input.id + 'Error');
    const group = input.closest('.form-group');
    errorEl.textContent = '';
    group.classList.remove('invalid');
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
        
        // Simple emoji version (no hover color)
        toggle.innerHTML = '👁️';
        
        wrapper.appendChild(toggle);
        
        // Add click event listener
        toggle.addEventListener('click', (e) => {
            e.preventDefault();
            const type = passwordInput.getAttribute('type') === 'password' ? 'text' : 'password';
            passwordInput.setAttribute('type', type);
            
            // Update emoji
            toggle.innerHTML = type === 'password' ? '👁️' : '👁️‍🗨️';
            
            // Focus back on password field
            passwordInput.focus();
        });
    }
}

function validateLoginForm() {
    let valid = true;

    // Clear JavaScript errors first
    clearError(username);
    clearError(password);
    
    // Hide the PHP server error message when validation runs
    if(serverError) {
        serverError.style.display = 'none';
    }

    const userVal = username.value.trim();
    const passVal = password.value.trim();

    // Minimal validation for LOGIN (only check if fields are non-empty)
    // Note: Username length check is retained as a good practice
    
    // Username Validation
    if (userVal === '') {
        setError(username, "Username is required.");
        valid = false;
    } 
    // Optional: If you want to strictly enforce length on blank submit:
    else if (userVal.length < 3) {
         setError(username, "Username must be at least 3 characters.");
         valid = false;
    }

    // Password Validation
    if (passVal === '') {
        setError(password, "Password is required.");
        valid = false;
    } else if (passVal.length < 6) {
         // Note: Enforcing minimum length on the client side
         setError(password, "Password must be at least 6 characters.");
         valid = false;
    }

    return valid;
}

document.addEventListener('DOMContentLoaded', () => {
     // If a server error exists, ensure both fields are highlighted
     if (serverError) {
        username.closest('.form-group').classList.add('invalid');
        password.closest('.form-group').classList.add('invalid');
     }
     
     // Create password toggle for login form
     if (password) {
        createPasswordToggle(password, false);
     }
});

form.addEventListener('submit', (e) => {
    if (!validateLoginForm()) {
        e.preventDefault();
        // Focus on the first invalid field
        document.querySelector('.form-group.invalid input')?.focus();
    }
});

// Clear validation when typing
[username, password].forEach(input => {
    input.addEventListener('input', () => {
        clearError(input);
        // Also clear the server error if the user starts typing
        if(serverError) {
            serverError.style.display = 'none';
        }
    });
});