import { StrictMode } from 'react';
import { createRoot } from 'react-dom/client';
import './css/fonts.css';
import './css/tokens.css';
import './css/base.css';
import './css/frame.css';
import './css/blocks.css';
import './css/form.css';
import './css/list.css';
import './css/act.css';
import './css/part.css';
import './css/peek.css';
import { follow } from './address';
import { App } from './App';

const place = document.getElementById('deck');
if (place === null) throw new Error('The page has no place for the panel.');
follow();
createRoot(place).render(
  <StrictMode>
    <App />
  </StrictMode>,
);
