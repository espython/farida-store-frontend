import { storePageRoute } from "../storePage";

const route = storePageRoute("returns");
export const generateMetadata = route.generateMetadata;
export default route.Page;
