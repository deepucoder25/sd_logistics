import { site } from './site';

// Details shown next to each certificate on /certificates/, keyed by the PDF's file name (without .pdf).
// Taken from the documents themselves. A PDF with no entry here is still listed, under its file name.
export interface CertificateInfo {
  title: string;
  issuer: string;
  /** The registration number, shown as a small tag under the title. */
  number?: [label: string, value: string];
  /** Where a visitor can check the number for themselves. */
  verify?: { label: string; href: string };
}

export const certificateInfo: Record<string, CertificateInfo> = {
  'gst-registration-certificate': {
    title: 'GST Registration Certificate',
    issuer: 'Goods and Services Tax, Government of India',
    number: site.gstin ? ['GSTIN', site.gstin] : undefined,
    verify: { label: 'Search this GSTIN on gst.gov.in', href: 'https://services.gst.gov.in/services/searchtp' },
  },
  'udyam-msme-registration-certificate': {
    title: 'Udyam (MSME) Registration Certificate',
    issuer: 'Ministry of Micro, Small and Medium Enterprises',
    number: site.udyam ? ['Udyam No.', site.udyam] : undefined,
    verify: { label: 'Verify on udyamregistration.gov.in', href: 'https://udyamregistration.gov.in/Udyam_Verify.aspx' },
  },
};
