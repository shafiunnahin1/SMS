// what the server said is wrong: the first field's message, else the message of the answer
export const problem = (e, t) => Object.values(e.response?.data?.errors ?? {})[0]?.[0] ?? e.response?.data?.message ?? t('common.error')
