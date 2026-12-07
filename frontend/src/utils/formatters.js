export function stripDigits(value) {
  return String(value || '').replace(/\D/g, '')
}

export function formatCpf(value) {
  const cpf = stripDigits(value).slice(0, 11)

  if (!cpf) return ''
  if (cpf.length <= 3) return cpf
  if (cpf.length <= 6) return cpf.replace(/^(\d{3})(\d+)/, '$1.$2')
  if (cpf.length <= 9) return cpf.replace(/^(\d{3})(\d{3})(\d+)/, '$1.$2.$3')

  return cpf.replace(/^(\d{3})(\d{3})(\d{3})(\d{2})$/, '$1.$2.$3-$4')
}

export function formatCnpj(value) {
  const cnpj = stripDigits(value).slice(0, 14)

  if (!cnpj) return ''
  if (cnpj.length <= 2) return cnpj
  if (cnpj.length <= 5) return cnpj.replace(/^(\d{2})(\d+)/, '$1.$2')
  if (cnpj.length <= 8) return cnpj.replace(/^(\d{2})(\d{3})(\d+)/, '$1.$2.$3')
  if (cnpj.length <= 12) return cnpj.replace(/^(\d{2})(\d{3})(\d{3})(\d+)/, '$1.$2.$3/$4')

  return cnpj.replace(/^(\d{2})(\d{3})(\d{3})(\d{4})(\d{2})$/, '$1.$2.$3/$4-$5')
}

export function formatDocument(value) {
  const digits = stripDigits(value).slice(0, 14)
  if (!digits) return ''
  return digits.length <= 11 ? formatCpf(digits) : formatCnpj(digits)
}

export function isValidCpf(value) {
  const cpf = stripDigits(value)
  if (cpf.length !== 11 || /^(\d)\1{10}$/.test(cpf)) {
    return false
  }

  for (let t = 9; t < 11; t++) {
    let sum = 0
    for (let i = 0; i < t; i++) {
      sum += Number(cpf[i]) * (t + 1 - i)
    }
    const digit = ((10 * sum) % 11) % 10
    if (Number(cpf[t]) !== digit) {
      return false
    }
  }

  return true
}

export function isValidCnpj(value) {
  const cnpj = stripDigits(value)
  if (cnpj.length !== 14 || /^(\d)\1{13}$/.test(cnpj)) {
    return false
  }

  const weights1 = [5, 4, 3, 2, 9, 8, 7, 6, 5, 4, 3, 2]
  const weights2 = [6, 5, 4, 3, 2, 9, 8, 7, 6, 5, 4, 3, 2]

  let sum = 0
  for (let i = 0; i < 12; i++) {
    sum += Number(cnpj[i]) * weights1[i]
  }
  let remainder = sum % 11
  const digit1 = remainder < 2 ? 0 : 11 - remainder
  if (Number(cnpj[12]) !== digit1) {
    return false
  }

  sum = 0
  for (let i = 0; i < 13; i++) {
    sum += Number(cnpj[i]) * weights2[i]
  }
  remainder = sum % 11
  const digit2 = remainder < 2 ? 0 : 11 - remainder

  return Number(cnpj[13]) === digit2
}

export function isValidDocument(value) {
  const digits = stripDigits(value)
  if (!digits) return true
  if (digits.length === 11) return isValidCpf(digits)
  if (digits.length === 14) return isValidCnpj(digits)
  return false
}

export function formatUserInitials(name) {
  const parts = String(name || '')
    .trim()
    .split(/\s+/)
    .filter(Boolean)

  if (parts.length === 0) return 'US'
  if (parts.length === 1) return parts[0].slice(0, 2).toUpperCase()

  return `${parts[0][0]}${parts[parts.length - 1][0]}`.toUpperCase()
}
