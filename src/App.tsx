/**
 * NEXORA Application Entry Point
 *
 * AuthProvider wraps the router. The module providers live inside the protected
 * layout (see app/routes), so their data disappears when the user signs out.
 */

import { RouterProvider } from 'react-router-dom';
import { AuthProvider } from './app/providers/AuthProvider';
import { router } from './app/routes';

export default function App() {
  return (
    <AuthProvider>
      <RouterProvider router={router} />
    </AuthProvider>
  );
}
