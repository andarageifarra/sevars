import client from './client'

/**
 * Public document verification. No authentication required —
 * the verification code itself is the credential.
 */
export function verifyCode(code) {
  return client.get(`/verify/${code}`)
}
