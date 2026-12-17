import { api } from './api.js';
import { showLogin, bindLogout } from './auth.js';
import { showWorkflows } from './workflows.js';
import { showBuilder } from './builder.js';
import { showExecutions, showExecution } from './executions.js';
import { showCredentials } from './credentials.js';

const app = document.getElementById('app');
const nav = document.getElementById('nav');

export async function route() {
  const hash = location.hash || '#/workflows';
  const parts = hash.replace(/^#\/?/, '').split('/');
  try {
    const me = await api('me');
    if (!me.user) {
      nav.classList.add('hidden');
      showLogin(app);
      return;
    }
    nav.classList.remove('hidden');
    document.getElementById('nav-user').textContent = me.user.email;
    bindLogout();
    if (parts[0] === 'workflow' && parts[1]) {
      await showBuilder(app, parts[1]);
    } else if (parts[0] === 'executions' && parts[1]) {
      await showExecutions(app, parts[1]);
    } else if (parts[0] === 'execution' && parts[1]) {
      await showExecution(app, parts[1]);
    } else if (parts[0] === 'credentials') {
      await showCredentials(app);
    } else {
      await showWorkflows(app);
    }
  } catch (e) {
    nav.classList.add('hidden');
    showLogin(app);
  }
}

window.addEventListener('hashchange', route);
route();
