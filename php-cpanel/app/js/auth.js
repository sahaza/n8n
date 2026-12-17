import { api } from './api.js';
import { route } from './main.js';

export function showLogin(app) {
  app.innerHTML = `
    <div class="login-box">
      <h1>Sign in</h1>
      <form id="login-form">
        <label for="email">Email</label>
        <input id="email" type="email" required autocomplete="username">
        <label for="password">Password</label>
        <input id="password" type="password" required autocomplete="current-password">
        <button type="submit">Sign in</button>
        <p class="error-text" id="login-error"></p>
      </form>
    </div>`;
  document.getElementById('login-form').addEventListener('submit', async (e) => {
    e.preventDefault();
    const err = document.getElementById('login-error');
    err.textContent = '';
    try {
      await api('login', {
        method: 'POST',
        body: {
          email: document.getElementById('email').value,
          password: document.getElementById('password').value,
        },
      });
      location.hash = '#/workflows';
      route();
    } catch (ex) {
      err.textContent = ex.message;
    }
  });
}

export function bindLogout() {
  const btn = document.getElementById('btn-logout');
  if (btn.dataset.bound) return;
  btn.dataset.bound = '1';
  btn.addEventListener('click', async () => {
    await api('logout', { method: 'POST' });
    location.hash = '#/workflows';
    route();
  });
}
