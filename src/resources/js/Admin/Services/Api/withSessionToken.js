// Laravel returns 419 before running the action, so this one failure is safe to retry.
export function withSessionToken(fetchToken) {
  let token;
  return async function submit(send) {
    try {
      return await send(token);
    } catch (error) {
      if (error.response?.status !== 419) throw error;
    }
    const session = await fetchToken();
    if (typeof session?.token !== 'string' || !session.token) throw new Error('Войдите в админку и повторите загрузку.');
    token = session.token;
    return send(token);
  };
}
