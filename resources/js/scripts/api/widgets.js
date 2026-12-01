import axios from 'axios'

const http = axios.create({
  baseURL: '/api/v1/widgets',
  withCredentials: true,
  headers: {
    Accept: 'application/json',
    'X-Requested-With': 'XMLHttpRequest',
  },
})

export const widgetsApi = {
  async catalog() {
    const { data } = await http.get('/catalog')
    return data
  },
  async preferences() {
    const { data } = await http.get('/preferences')
    return data?.preferences || data
  },
  async updatePreferences(patch) {
    const { data } = await http.patch('/preferences', patch)
    return data?.preferences || data
  },
  async preview(params = {}) {
    const { data } = await http.get('/preview', { params })
    return data
  },
  async listDevices() {
    const { data } = await http.get('/devices')
    return data?.devices || []
  },
  async revokeDevice(deviceUuid) {
    const { data } = await http.delete(`/devices/${encodeURIComponent(deviceUuid)}`)
    return data
  },
}

export default widgetsApi