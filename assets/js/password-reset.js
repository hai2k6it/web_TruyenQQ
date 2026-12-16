const tokenField = document.querySelector('#token');
const token = location.hash.slice(1);
if (/^[a-f0-9]{64}$/.test(token)) {
    tokenField.value = token;
}
if (location.hash) {
    history.replaceState(null, '', location.pathname);
}
document.querySelector('#reset-form').hidden = !tokenField.value;
document.querySelector('#missing-token').hidden = Boolean(tokenField.value);
