import { storePageRoute } from "../storePage";

const route = storePageRoute("shipping");
export const generateMetadata = route.generateMetadata;
export default route.Page;
// The text lives in WordPress, which the build cannot reach (keys are runtime only):
// render on request; the fetch itself stays cached for a minute.
export const dynamic = "force-dynamic";
