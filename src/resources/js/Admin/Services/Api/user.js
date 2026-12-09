import { post } from './query';

const ban = async (params) => {
  return await post('/admin/user/ban', params, { notifyValidationError: false });
}

const toggleEmailVerification = async (params) => {
  return await post('/admin/user/toggle-email-verification', params, { notifyValidationError: false });
}

export default {
  ban,
  toggleEmailVerification,
};
