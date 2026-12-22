import { StrictMode } from 'react';
import { createRoot } from 'react-dom/client';
import '../design/css/tokens.css';
import '../design/css/base.css';
import '../design/css/components.css';
import './deck.css';
import { App } from './App';

const place = document.getElementById('deck');
if (place === null) throw new Error('The page has no place for the panel.');
createRoot(place).render(
  <StrictMode>
    <App />
  </StrictMode>,
);
