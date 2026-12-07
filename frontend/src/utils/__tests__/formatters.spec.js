import { describe, expect, it } from 'vitest'
import {
  formatCnpj,
  formatCpf,
  formatDocument,
  formatUserInitials,
  isValidCnpj,
  isValidCpf,
  isValidDocument,
  stripDigits,
} from '../formatters'

describe('formatters', () => {
  it('formats and strips CPF and CNPJ correctly', () => {
    expect(stripDigits('529.982.247-25')).toBe('52998224725')
    expect(formatCpf('52998224725')).toBe('529.982.247-25')
    expect(formatCnpj('11222333000181')).toBe('11.222.333/0001-81')
    expect(formatDocument('52998224725')).toBe('529.982.247-25')
    expect(formatDocument('11222333000181')).toBe('11.222.333/0001-81')
  })

  it('validates CPF and CNPJ check digits', () => {
    expect(isValidCpf('529.982.247-25')).toBe(true)
    expect(isValidCpf('111.111.111-11')).toBe(false)
    expect(isValidCpf('529.982.247-20')).toBe(false)

    expect(isValidCnpj('11.222.333/0001-81')).toBe(true)
    expect(isValidCnpj('11.222.333/0001-80')).toBe(false)

    expect(isValidDocument('52998224725')).toBe(true)
    expect(isValidDocument('11222333000181')).toBe(true)
    expect(isValidDocument('12345')).toBe(false)
  })

  it('formats user initials cleanly', () => {
    expect(formatUserInitials('Administrador')).toBe('AD')
    expect(formatUserInitials('Maria Clara Souza')).toBe('MS')
    expect(formatUserInitials('')).toBe('US')
  })
})
