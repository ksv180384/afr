import { usePage } from '@inertiajs/vue3';
import { createAccountRepository } from './accountRepository.js';

export function useAccountRepository() {
  const page = usePage();
  return createAccountRepository({
    resetVersion: owner => {
      const user = page.props.auth?.user;
      return user?.id === owner ? page.props.practiceResetVersion : 0;
    },
  });
}
