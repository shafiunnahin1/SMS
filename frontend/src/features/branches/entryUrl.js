/** D250 MB.3: the branch host takes the one-time code from the address fragment (never sent to a server log) */
export const entryUrl = (host, code) => `${window.location.protocol}//${host}/branch-entry#${code}`
