const password = document.querySelector('#password');
const toggle = document.querySelector('.login-password-toggle');

toggle.hidden = false;
toggle.addEventListener('click', () => {
    const show = password.type === 'password';
    password.type = show ? 'text' : 'password';
    toggle.setAttribute('aria-label', show ? 'Hide password' : 'Show password');
});
